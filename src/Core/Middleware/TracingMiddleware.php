<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Middleware;

use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware that opens the SERVER span of each request.
 *
 * The span continues the trace of the incoming traceparent header and is
 * named "METHOD route" when the router put the route in the request
 * attribute (kariricode/http sets `_route`; register this middleware where
 * routing already happened). 5xx responses and exceptions mark the span
 * Error; 4xx stay Unset, as OpenTelemetry's HTTP conventions require for
 * server spans.
 *
 * Preconditions: the incoming headers are untrusted; a malformed
 * traceparent starts a new trace instead of failing the request.
 *
 * Thread-safety: stateless; the span is the active span of the fiber that
 * serves the request.
 *
 * Side effects: starts and ends one span per request.
 *
 * Example: `$handler->pipe(new TracingMiddleware($provider->tracerFactory()));`
 *
 * References: OpenTelemetry HTTP semantic conventions, W3C Trace Context, ADR-014.
 *
 * @api
 */
final readonly class TracingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Tracer $tracer,
        private Propagator $propagator = new W3CTraceContext(),
        private string $routeAttribute = '_route',
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $route = $request->getAttribute($this->routeAttribute);
        $route = is_string($route) && $route !== '' ? $route : null;
        $method = $request->getMethod();

        $span = $this->tracer->startSpan(
            name: $route === null ? $method : "{$method} {$route}",
            kind: SpanKind::Server,
            parent: $this->propagator->extract(self::headers($request)),
        );
        $span->setAttribute('http.request.method', $method);
        $span->setAttribute('url.path', $request->getUri()->getPath());
        $span->setAttribute('url.scheme', $request->getUri()->getScheme() === 'https' ? 'https' : 'http');
        if ($route !== null) {
            $span->setAttribute('http.route', $route);
        }

        try {
            $response = $handler->handle($request);
            $span->setAttribute('http.response.status_code', $response->getStatusCode());
            if ($response->getStatusCode() >= 500) {
                $span->setStatus(SpanStatus::Error);
            }

            return $response;
        } catch (\Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(SpanStatus::Error, $exception::class);

            throw $exception;
        } finally {
            $span->end();
        }
    }

    /** @return array<string, string> lower-case names, first value of each header */
    private static function headers(ServerRequestInterface $request): array
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = $values[0] ?? '';
        }

        return $headers;
    }
}
