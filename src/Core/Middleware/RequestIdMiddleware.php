<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Middleware;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Core\Security\SecurityEvent;
use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\RequestId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Random\Randomizer;

/**
 * PSR-15 middleware giving each request a correlation ID.
 *
 * Keeps a well-formed incoming ID and generates one otherwise (see
 * RequestId), stores it in the ContextStorage for log enrichment, exposes
 * it as the `request_id` attribute and echoes it in the response header.
 *
 * Preconditions: it runs first, so every later middleware and log line of
 * the request sees the ID; the ContextStorage is the one the logger's
 * ContextEnrichmentProcessor reads.
 *
 * Thread-safety: stateless; the ID lives in the current fiber's context.
 *
 * Side effects: writes the RequestId slot of the current context; with a
 * recorder, reports a replaced header as `input_validation_fail` (ADR-018).
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Observability\Core\FiberContextStorage;
 * use KaririCode\Observability\Core\Middleware\RequestIdMiddleware;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $handler = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return new Response(200);
 *     }
 * };
 * $middleware = new RequestIdMiddleware(new FiberContextStorage());
 * $request = new ServerRequest('GET', '/orders', ['X-Request-ID' => 'req-8f31']);
 *
 * $response = $middleware->process($request, $handler);
 *
 * assert($response->getHeaderLine('X-Request-ID') === 'req-8f31');
 * ```
 *
 * References: ADR-012, ADR-014, ADR-018.
 *
 * @api
 */
final readonly class RequestIdMiddleware implements MiddlewareInterface
{
    public const string ATTRIBUTE = 'request_id';

    public function __construct(
        private ContextStorage $context,
        private string $header = 'X-Request-ID',
        private Randomizer $randomizer = new Randomizer(),
        private ?SecurityEventRecorder $securityEvents = null,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine($this->header);
        $requestId = RequestId::fromHeader($header);
        if ($requestId === null) {
            if ($header !== '') {
                $this->securityEvents?->record(new SecurityEvent(type: 'input_validation_fail', level: LogLevel::Warning, description: 'A malformed request ID header was replaced', header: strtolower($this->header)));
            }
            $requestId = RequestId::generate($this->randomizer);
        }
        $this->context->store(RequestId::class, $requestId);

        return $handler
            ->handle($request->withAttribute(self::ATTRIBUTE, $requestId->value))
            ->withHeader($this->header, $requestId->value);
    }
}
