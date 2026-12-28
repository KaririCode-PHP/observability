<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\LogLevel;

/**
 * Records structured log entries at the eight RFC 5424 severities,
 * correlated with the active trace when there is one.
 *
 * Implementations never throw: a logging failure degrades silently and
 * never interrupts the code that logs. LoggerAdapter adapts any Logger to
 * PSR-3 for libraries that expect a Psr\Log\LoggerInterface.
 *
 * Preconditions: with the JSON handlers, context values are
 * JSON-encodable: the handler's JsonException is swallowed with the rest,
 * so an entry whose context cannot be encoded is lost.
 *
 * Thread-safety: one logger may be shared by the fibers of a process; each
 * entry is built and handled independently.
 *
 * Side effects: the writes of the handlers it dispatches to.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger(channel: 'orders');
 * $logger->addHandler($handler);
 *
 * $logger->info('Order placed', ['order_id' => 42]);
 * $logger->log(LogLevel::Warning, 'Retrying payment', ['attempt' => 2]);
 *
 * [$placed, $retry] = $handler->captured();
 * assert($placed->context === ['order_id' => 42] && $retry->level === LogLevel::Warning);
 * ```
 *
 * References: ADR-001, ADR-014; RFC 5424 §6.2.1; SPEC-001 §7.
 *
 * @api
 */
interface Logger
{
    /** @param array<string, mixed> $context */
    public function log(LogLevel $level, string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function emergency(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function alert(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function critical(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function notice(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void;
}
