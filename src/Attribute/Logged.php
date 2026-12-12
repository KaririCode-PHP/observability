<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Enum\LogLevel;

/**
 * Marks a method for structured log lines on entry, exit and exception,
 * each at its own level.
 *
 * The lines go through the logger's processors, so they carry the trace
 * and span ids of the active span (ContextEnrichmentProcessor) and pass
 * its redaction.
 *
 * Preconditions: logArgs and logResult are enabled only for values that
 * hold no secrets; strings are logged verbatim (first 256 characters).
 *
 * Thread-safety: an attribute; immutable.
 *
 * Side effects: none by itself; ServiceInstrumentor reads it.
 *
 * Example:
 *
 *     #[Logged(entryLevel: LogLevel::Info, logArgs: true)]
 *     public function cancel(string $orderId): void { ... }
 *
 * References: ADR-004; SPEC-001 §10.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Logged
{
    /**
     * @param LogLevel $entryLevel  Log level for method entry
     * @param LogLevel $exitLevel   Log level for method exit
     * @param LogLevel $errorLevel  Log level for exceptions
     * @param bool $logArgs         Include serialized arguments in entry log
     * @param bool $logResult       Include serialized return value in exit log
     * @param ?string $message      Custom log message template (null = auto-generated)
     */
    public function __construct(
        public LogLevel $entryLevel = LogLevel::Debug,
        public LogLevel $exitLevel = LogLevel::Debug,
        public LogLevel $errorLevel = LogLevel::Error,
        public bool $logArgs = false,
        public bool $logResult = false,
        public ?string $message = null,
    ) {}
}
