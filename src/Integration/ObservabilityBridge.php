<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Request lifecycle hooks for kariricode/router and kariricode/http.
 *
 * Continues the upstream trace (ids, sampled flag, tracestate), opens a
 * SERVER span named after the HTTP method, adds http.route once the router
 * matches, and closes the span with Error only for 5xx — OpenTelemetry
 * HTTP semantic conventions. Transport-neutral hooks (ARFA 1.3 P4).
 *
 * Preconditions: onRequestStart() and onRequestEnd() run on the fiber
 * that serves the request, in that order; headers are flat strings.
 *
 * Thread-safety: stateless; the request's span is the fiber's active span.
 *
 * Side effects: a span, metric writes (http.requests, http.route_matches,
 * http.duration_ms, http.responses, http.errors) and an Error log line
 * on failure.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\ObservabilityFacade;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Integration\ObservabilityBridge;
 *
 * $metrics = new MetricRegistry();
 * $tracer = new Tracer();
 * $bridge = new ObservabilityBridge(
 *     new ObservabilityFacade(new StructuredLogger(), $metrics, $tracer),
 * );
 *
 * $bridge->onRequestStart('GET', '/orders/42');
 * $bridge->onRouteMatched('/orders/{id}');
 * $bridge->onRequestEnd(200, 12.5);
 *
 * assert($tracer->activeSpan() === null);
 * assert(isset($metrics->collect()->counters['http.responses{status=200}']));
 * ```
 *
 * References: ADR-002, ADR-007; OpenTelemetry HTTP semantic conventions;
 * ARFA 1.3 P4.
 *
 * @api
 */
final readonly class ObservabilityBridge
{
    public function __construct(
        private Observability $observability,
        private Propagator $propagator = new W3CTraceContext(),
    ) {}

    /** @param array<string, string> $headers */
    public function onRequestStart(string $method, string $uri, array $headers = []): void
    {
        $span = $this->observability->startSpan(name: $method, kind: SpanKind::Server, parent: $this->propagator->extract($headers));

        $path = parse_url($uri, PHP_URL_PATH);
        $span->setAttribute('http.request.method', $method);
        $span->setAttribute('url.path', is_string($path) ? $path : $uri);

        $this->observability->increment('http.requests', labels: ['method' => $method]);
    }

    public function onRouteMatched(string $routePattern): void
    {
        $this->observability->activeSpan()?->setAttribute('http.route', $routePattern);
        $this->observability->increment('http.route_matches', labels: ['route' => $routePattern]);
    }

    public function onRequestEnd(int $statusCode, float $durationMs): void
    {
        $span = $this->observability->activeSpan();
        if ($span !== null) {
            $span->setAttribute('http.response.status_code', $statusCode);
            if ($statusCode >= 500) {
                $span->setStatus(SpanStatus::Error);
            }
            $span->end();
        }

        $this->observability->histogram('http.duration_ms', $durationMs);
        $this->observability->increment('http.responses', labels: ['status' => (string) $statusCode]);
    }

    public function onRequestError(\Throwable $error): void
    {
        $span = $this->observability->activeSpan();
        $span?->recordException($error);
        $span?->setStatus(SpanStatus::Error, $error::class);

        $this->observability->increment('http.errors', labels: ['exception' => $error::class]);
        $this->observability->log(level: LogLevel::Error, message: 'Request failed', context: ['exception' => $error::class]);
    }
}
