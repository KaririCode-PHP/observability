<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends an OTLP payload through a PSR-18 HTTP client, the transport that
 * OtlpJsonExporter::withTransport() takes: the client the application already configures (its
 * TLS settings, proxy, timeouts, retries and tracing middleware) carries
 * the telemetry too, in place of the exporter's PHP-stream transport. Only
 * a 2xx answer counts as delivered; an exception of the client is a failed
 * delivery, which the exporter's retries and circuit breaker count.
 *
 * Preconditions: the client does not follow a redirect of the POST as a
 * GET; its own timeout applies, since PSR-18 sets none per request, so the
 * exporter's timeoutMs is not used here.
 *
 * Thread-safety: stateless; the client decides how it shares connections.
 *
 * Side effects: one HTTP POST per call.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Observability\Integration\HttpClientTransport;
 * use Psr\Http\Client\ClientInterface;
 * use Psr\Http\Message\RequestInterface;
 * use Psr\Http\Message\ResponseInterface;
 *
 * $client = new class implements ClientInterface {
 *     public ?RequestInterface $sent = null;
 *     public function sendRequest(RequestInterface $request): ResponseInterface
 *     {
 *         $this->sent = $request;
 *         return new Response(200);
 *     }
 * };
 * $factory = new HttpFactory();
 * $transport = new HttpClientTransport($client, $factory, $factory);
 *
 * assert($transport('https://otel.internal/v1/traces', '{}', ['x-api-key' => 'k1'], 1000));
 * assert($client->sent?->getMethod() === 'POST' && $client->sent->getHeaderLine('x-api-key') === 'k1');
 * ```
 *
 * References: ADR-023; PSR-17; PSR-18; OTLP/HTTP
 * (https://opentelemetry.io/docs/specs/otlp/#otlphttp).
 *
 * @api
 */
final readonly class HttpClientTransport
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {}

    /** @param array<string, string> $headers the exporter's headers, Content-Type included */
    public function __invoke(string $endpoint, string $payload, array $headers, int $timeoutMs): bool
    {
        $request = $this->requests->createRequest('POST', $endpoint)->withBody($this->streams->createStream($payload));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        try {
            $status = $this->client->sendRequest($request)->getStatusCode();
        } catch (ClientExceptionInterface) {
            return false;
        }

        return $status >= 200 && $status < 300;
    }
}
