<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Middleware;

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Middleware\MetricsMiddleware;
use KaririCode\Observability\Core\Middleware\RequestIdMiddleware;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\Tests\Fixture\Clock\SteppingClock;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\ValueObject\RequestId;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The three PSR-15 middlewares against real PSR-7 messages (kariricode/http).
 */
final class MiddlewareTest extends TestCase
{
    private const string TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string PARENT_SPAN_ID = '00f067aa0ba902b7';

    private HttpFactory $http;

    protected function setUp(): void
    {
        $this->http = new HttpFactory();
    }

    // ── TracingMiddleware ────────────────────────────────────────────────

    #[Test]
    public function tracingMiddlewareContinuesTheIncomingTraceAndNamesTheSpanByRoute(): void
    {
        $exporter = new SpyExporter();
        $tracer = new Tracer(exporter: $exporter, options: new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()));
        $request = $this->http->createServerRequest('GET', 'https://shop.test/orders/42')
            ->withHeader('traceparent', '00-' . self::TRACE_ID . '-' . self::PARENT_SPAN_ID . '-01')
            ->withAttribute('_route', '/orders/{id}');

        $response = new TracingMiddleware($tracer)->process($request, $this->respondWith(200));

        $span = $this->onlySpan($exporter);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('GET /orders/{id}', $span->name);
        self::assertSame(SpanKind::Server, $span->kind);
        self::assertSame(self::TRACE_ID, $span->traceId);
        self::assertSame(self::PARENT_SPAN_ID, $span->parentSpanId);
        self::assertSame('https', $span->attributes['url.scheme'] ?? null);
        self::assertSame('/orders/{id}', $span->attributes['http.route'] ?? null);
        self::assertSame(SpanStatus::Unset, $span->status);
        self::assertNull($tracer->activeSpan(), 'The server span ends with the request');
    }

    #[Test]
    public function tracingMiddlewareMarksServerErrorsButNotClientErrors(): void
    {
        $exporter = new SpyExporter();
        $tracer = new Tracer(exporter: $exporter, options: new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()));
        $middleware = new TracingMiddleware($tracer);
        $request = $this->http->createServerRequest('GET', '/orders');

        $middleware->process($request, $this->respondWith(404));
        $middleware->process($request, $this->respondWith(503));

        $statuses = array_map(static fn(array $batch): mixed => $batch[0] instanceof Span ? $batch[0]->status : null, $exporter->batches);
        self::assertSame([SpanStatus::Unset, SpanStatus::Error], $statuses);
    }

    #[Test]
    public function tracingMiddlewareRecordsTheExceptionClassWithoutItsMessage(): void
    {
        $exporter = new SpyExporter();
        $tracer = new Tracer(exporter: $exporter, options: new TracerOptions(batchSize: 1, sampler: new AlwaysOnSampler()));

        try {
            new TracingMiddleware($tracer)->process(
                $this->http->createServerRequest('POST', '/orders'),
                $this->failWith(new \RuntimeException('card 4111 1111 1111 1111 declined')),
            );
            self::fail('The exception must propagate');
        } catch (\RuntimeException) {
        }

        $span = $this->onlySpan($exporter);
        self::assertSame(SpanStatus::Error, $span->status);
        self::assertSame(\RuntimeException::class, $span->statusDescription);
        self::assertNull($tracer->activeSpan());
    }

    // ── MetricsMiddleware ────────────────────────────────────────────────

    #[Test]
    public function metricsMiddlewareRecordsMillisecondsForTheConfiguredBuckets(): void
    {
        $metrics = new ObservabilityServiceProvider(['metrics' => ['buckets' => [50.0, 100.0, 250.0]]])->metricCollectorFactory();

        new MetricsMiddleware($metrics, new SteppingClock(step: 120_000_000))->process($this->http->createServerRequest('GET', '/'), $this->respondWith(200));

        $histogram = array_values($metrics->collect()->histograms)[0] ?? self::fail('histogram expected');
        self::assertSame(['50' => 0, '100' => 0, '250' => 1, '+Inf' => 1], $histogram->buckets());
        self::assertSame(120.0, $histogram->sum());
    }

    #[Test]
    public function metricsMiddlewareLabelsByRouteAndMeasuresWithTheClock(): void
    {
        $metrics = new MetricRegistry();
        $clock = new FrozenClock(startNanos: 0);
        $handler = new class ($clock, $this->http) implements RequestHandlerInterface {
            public function __construct(private FrozenClock $clock, private HttpFactory $http) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->clock->advanceNanos(12_500_000);

                return $this->http->createResponse(201);
            }
        };

        new MetricsMiddleware($metrics, $clock)->process(
            $this->http->createServerRequest('POST', '/orders/42')->withAttribute('_route', 'orders.create'),
            $handler,
        );

        $collected = $metrics->collect();
        $names = array_map(static fn(object $metric): string => $metric->name, [...$collected->counters, ...$collected->histograms]);
        self::assertContains('http.server.requests', $names);
        self::assertContains('http.server.responses', $names);
        self::assertContains('http.server.duration_ms', $names);
        self::assertStringContainsString('route="orders.create"', $this->prometheusText($metrics));
        self::assertStringContainsString('status="201"', $this->prometheusText($metrics));
        self::assertStringNotContainsString('/orders/42', $this->prometheusText($metrics), 'Raw paths must never become labels');
    }

    /** The method is what the client sent: each invented one would add series that a worker keeps for ever. */
    #[Test]
    #[Group('fail-closed')]
    public function metricsMiddlewareCountsUnknownMethodsAsOne(): void
    {
        $metrics = new MetricRegistry();
        $middleware = new MetricsMiddleware($metrics);

        foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'CONNECT', 'OPTIONS', 'TRACE', 'QUERY', 'BREW', 'PROPFIND', 'get', 'X1', 'X2'] as $method) {
            $middleware->process($this->http->createServerRequest($method, '/'), $this->respondWith(200));
        }

        $requests = [];
        foreach ($metrics->collect()->counters as $counter) {
            if ($counter->name === 'http.server.requests') {
                $requests[$counter->labels['method']] = $counter->value();
            }
        }
        self::assertSame(['GET' => 1.0, 'HEAD' => 1.0, 'POST' => 1.0, 'PUT' => 1.0, 'PATCH' => 1.0, 'DELETE' => 1.0, 'CONNECT' => 1.0, 'OPTIONS' => 1.0, 'TRACE' => 1.0, 'QUERY' => 1.0, '_OTHER' => 5.0], $requests);
    }

    #[Test]
    public function metricsMiddlewareCountsErrorsAndLabelsUnmatchedRequests(): void
    {
        $metrics = new MetricRegistry();

        try {
            new MetricsMiddleware($metrics)->process(
                $this->http->createServerRequest('GET', '/nowhere'),
                $this->failWith(new \LogicException('bad')),
            );
        } catch (\LogicException) {
        }

        $text = $this->prometheusText($metrics);
        self::assertStringContainsString('exception="LogicException"', $text);
        self::assertStringContainsString('route="unmatched"', $text);
    }

    // ── RequestIdMiddleware ──────────────────────────────────────────────

    #[Test]
    public function requestIdMiddlewareGeneratesAnIdWhenMissing(): void
    {
        $storage = new FiberContextStorage();
        $handler = $this->respondWith(200);

        $response = new RequestIdMiddleware($storage)->process($this->http->createServerRequest('GET', '/'), $handler);

        $id = $response->getHeaderLine('X-Request-ID');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
        self::assertSame($id, $storage->find(RequestId::class)?->value);
        self::assertSame($id, $handler->received?->getAttribute(RequestIdMiddleware::ATTRIBUTE));
    }

    #[Test]
    public function requestIdMiddlewareKeepsAWellFormedIncomingId(): void
    {
        $storage = new FiberContextStorage();
        $request = $this->http->createServerRequest('GET', '/')->withHeader('X-Request-ID', 'custom-id.123');

        $response = new RequestIdMiddleware($storage)->process($request, $this->respondWith(200));

        self::assertSame('custom-id.123', $response->getHeaderLine('X-Request-ID'));
        self::assertSame('custom-id.123', $storage->find(RequestId::class)?->value);
    }

    #[Group('fail-closed')]
    #[Test]
    public function requestIdMiddlewareReplacesAnIdThatCouldInjectLogLines(): void
    {
        $storage = new FiberContextStorage();
        $request = $this->http->createServerRequest('GET', '/')->withHeader('X-Request-ID', 'abc" level=critical msg="forged');

        $response = new RequestIdMiddleware($storage)->process($request, $this->respondWith(200));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $response->getHeaderLine('X-Request-ID'));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** @return RequestHandlerInterface&object{received: ?ServerRequestInterface} */
    private function respondWith(int $status): RequestHandlerInterface
    {
        return new class ($this->http, $status) implements RequestHandlerInterface {
            public ?ServerRequestInterface $received = null;

            public function __construct(private HttpFactory $http, private int $status) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->received = $request;

                return $this->http->createResponse($this->status);
            }
        };
    }

    private function failWith(\Throwable $failure): RequestHandlerInterface
    {
        return new class ($failure) implements RequestHandlerInterface {
            public function __construct(private \Throwable $failure) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->failure;
            }
        };
    }

    private function onlySpan(SpyExporter $exporter): Span
    {
        $span = $exporter->batches[0][0] ?? null;
        if (!$span instanceof Span) {
            self::fail('Exactly one exported Span was expected');
        }

        return $span;
    }

    private function prometheusText(MetricRegistry $metrics): string
    {
        return new PrometheusExporter($metrics)->render();
    }
}
