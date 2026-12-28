<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging;

use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Enum\LogLevel;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * PSR-3 view of an observability Logger, for every component and library
 * that types against Psr\Log\LoggerInterface — the ecosystem uses PSR-3
 * for logging (contract ADR-001).
 *
 * Levels are the eight RFC 5424 names, case-insensitive; any other value
 * throws Psr\Log\InvalidArgumentException, as PSR-3 requires. The message
 * passes through unchanged (placeholders stay for the sink) and the
 * context stays structured, so redaction and enrichment still apply.
 *
 * Preconditions: the level is one of the eight PSR-3 names.
 *
 * Thread-safety: immutable; the wrapped logger keeps its own rules.
 *
 * Side effects: whatever the wrapped logger does.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\LoggerAdapter;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger();
 * $logger->addHandler($handler);
 *
 * $psr = new LoggerAdapter($logger);   // a Psr\Log\LoggerInterface
 * $psr->warning('Card expires soon', ['customer' => 42]);
 *
 * assert($handler->captured()[0]->level === LogLevel::Warning);
 * ```
 *
 * References: PSR-3, ADR-014.
 *
 * @api
 */
final readonly class LoggerAdapter implements LoggerInterface
{
    use LoggerTrait;

    public function __construct(
        private Logger $logger,
    ) {}

    /** @param array<array-key, mixed> $context */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $structured = [];
        foreach ($context as $key => $value) {
            $structured[(string) $key] = $value;
        }

        $this->logger->log(level: self::level($level), message: (string) $message, context: $structured);
    }

    private static function level(mixed $level): LogLevel
    {
        if (is_string($level)) {
            foreach (LogLevel::cases() as $case) {
                if (strcasecmp($case->name, $level) === 0) {
                    return $case;
                }
            }
        }

        throw new InvalidArgumentException('Unknown PSR-3 log level: use one of the eight RFC 5424 names.');
    }
}
