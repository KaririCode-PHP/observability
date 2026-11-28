<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Enum\LogLevel;

/**
 * Marks a method for automatic structured log emission.
 *
 * Produces log entries on method entry, exit, and exception.
 * Context automatically includes trace_id and span_id from
 * the active span (via ContextStorage).
 *
 * Ecosystem integration points:
 * - ServiceInstrumentor: Reads via reflection, wraps callables
 * - ProcessorPipeline: Composable with #[Traced] and #[Metered]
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
