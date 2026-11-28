<?php

declare(strict_types=1);

namespace KaririCode\Observability\Middleware;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Security\SecurityEvent;
use KaririCode\Observability\Security\SecurityEventRecorder;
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
 * Side effects: writes the RequestId slot of the current context; with a
 * recorder, reports a replaced header as `input_validation_fail` (ADR-018).
 *
 * Example: `$handler->pipe(new RequestIdMiddleware($contextStorage));`
 *
 * References: ADR-012, ADR-014.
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
                $this->securityEvents?->record(new SecurityEvent('input_validation_fail', LogLevel::Warning, 'A malformed request ID header was replaced', strtolower($this->header)));
            }
            $requestId = RequestId::generate($this->randomizer);
        }
        $this->context->store(RequestId::class, $requestId);

        return $handler
            ->handle($request->withAttribute(self::ATTRIBUTE, $requestId->value))
            ->withHeader($this->header, $requestId->value);
    }
}
