<?php

declare(strict_types=1);

namespace KaririCode\Observability\Middleware;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\SystemClock;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware recording request count, responses by status, errors
 * and duration.
 *
 * Labels are the method and the route from the request attribute — never
 * the raw path, whose IDs would explode label cardinality. Requests the
 * router did not match are labelled `unmatched`.
 *
 * Side effects: three metric writes per request.
 *
 * Example: `$handler->pipe(new MetricsMiddleware($provider->metricCollectorFactory()));`
 *
 * References: ADR-014, SPEC-001 §6.
 */
final readonly class MetricsMiddleware implements MiddlewareInterface
{
    private const string UNMATCHED = 'unmatched';

    public function __construct(
        private MetricCollector $metrics,
        private Clock $clock = new SystemClock(),
        private string $routeAttribute = '_route',
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $route = $request->getAttribute($this->routeAttribute);
        $labels = [
            'method' => $request->getMethod(),
            'route'  => is_string($route) && $route !== '' ? $route : self::UNMATCHED,
        ];

        $this->metrics->increment('http.server.requests', 1.0, $labels);
        $start = $this->clock->nanotime();

        try {
            $response = $handler->handle($request);
            $this->metrics->increment('http.server.responses', 1.0, [...$labels, 'status' => (string) $response->getStatusCode()]);

            return $response;
        } catch (\Throwable $exception) {
            $this->metrics->increment('http.server.errors', 1.0, [...$labels, 'exception' => $exception::class]);

            throw $exception;
        } finally {
            $this->metrics->histogram('http.server.duration_ms', (float) ($this->clock->nanotime() - $start) / 1e6, $labels);
        }
    }
}
