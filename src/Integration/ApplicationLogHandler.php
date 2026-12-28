<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel as PsrLogLevel;

/**
 * Hands each log entry to a PSR-3 logger, so the application's logging
 * library formats, routes and stores what this package logs: the channels,
 * formatters, rotation and sinks of kariricode/logging, or any other PSR-3
 * implementation. The entry's trace and span ids go into the context as
 * `trace_id` and `span_id`, the names OpenTelemetry gives them in log
 * formats other than OTLP; turn them off when the PSR-3 logger adds the trace itself, as
 * kariricode/logging does with its TraceContextProcessor and
 * CurrentTraceparent.
 *
 * Preconditions: the PSR-3 logger is not a view of the same
 * StructuredLogger (LoggerAdapter over it), which would send each entry back
 * to this handler.
 *
 * Thread-safety: stateless; the PSR-3 logger decides how it serializes its
 * own writes.
 *
 * Side effects: one call to the PSR-3 logger per entry; StructuredLogger
 * catches what it throws, so the code that logs is never interrupted.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Integration\ApplicationLogHandler;
 * use Psr\Log\AbstractLogger;
 *
 * $application = new class extends AbstractLogger {   // the application's own PSR-3 logger
 *     public array $records = [];
 *     public function log($level, string|\Stringable $message, array $context = []): void
 *     {
 *         $this->records[] = [$level, (string) $message];
 *     }
 * };
 *
 * $logger = new StructuredLogger();
 * $logger->addHandler(new ApplicationLogHandler($application));
 * $logger->warning('Stock below threshold');
 *
 * assert($application->records === [['warning', 'Stock below threshold']]);
 * ```
 *
 * References: ADR-023; PSR-3; OpenTelemetry, Trace Context in non-OTLP
 * Log Formats (https://opentelemetry.io/docs/specs/otel/compatibility/logging_trace_context/).
 *
 * @api
 */
final readonly class ApplicationLogHandler implements LogHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private bool $includeTraceFields = true,
    ) {}

    #[\Override]
    public function handle(LogEntry $entry): void
    {
        $context = $entry->context;

        if ($this->includeTraceFields && $entry->traceId !== null && $entry->spanId !== null) {
            $context['trace_id'] = $entry->traceId;
            $context['span_id'] = $entry->spanId;
        }

        $this->logger->log(level: self::psrLevel($entry->level), message: $entry->message, context: $context);
    }

    public function __invoke(LogEntry $entry): void
    {
        $this->handle($entry);
    }

    private static function psrLevel(LogLevel $level): string
    {
        return match ($level) {
            LogLevel::Emergency => PsrLogLevel::EMERGENCY,
            LogLevel::Alert     => PsrLogLevel::ALERT,
            LogLevel::Critical  => PsrLogLevel::CRITICAL,
            LogLevel::Error     => PsrLogLevel::ERROR,
            LogLevel::Warning   => PsrLogLevel::WARNING,
            LogLevel::Notice    => PsrLogLevel::NOTICE,
            LogLevel::Info      => PsrLogLevel::INFO,
            LogLevel::Debug     => PsrLogLevel::DEBUG,
        };
    }
}
