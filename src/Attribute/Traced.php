<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Enum\SpanKind;

/**
 * Marks a method for tracing by {@see Handler\ServiceInstrumentor}.
 *
 * The span records duration and, on exception, Error status plus an
 * "exception" event. Successful calls stay Unset: per the OpenTelemetry
 * Trace API, instrumentation does not claim Ok on the application's behalf.
 *
 * Preconditions: recordArgs and recordResult are enabled only for values
 * that hold no secrets; strings are recorded verbatim (first 256
 * characters).
 *
 * Thread-safety: an attribute; immutable.
 *
 * Side effects: none by itself; ServiceInstrumentor reads it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Traced;
 * use KaririCode\Observability\Core\Exporter\JsonExporter;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * final class Inventory
 * {
 *     #[Traced(spanName: 'stock.reserve', attributes: ['warehouse' => 'north'])]
 *     public function reserve(): void {}
 * }
 *
 * $exporter = new JsonExporter('php://output');
 * $tracer = new Tracer($exporter);
 * ob_start();
 * (new ServiceInstrumentor($tracer))->createProxy(new Inventory())->reserve();
 * $tracer->flush();
 * $line = (string) ob_get_clean();
 *
 * assert(str_contains($line, '"name":"stock.reserve"') && str_contains($line, '"north"'));
 * ```
 *
 * References: ADR-004, ADR-009; OpenTelemetry trace API, Set Status.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Traced
{
    /**
     * @param ?string $spanName Defaults to "{snake_class}.{snake_method}"
     * @param array<string, string|int|float|bool> $attributes Static attributes on every span
     * @param bool $recordArgs Adds arguments as arg.0, arg.1, ... (strings capped at 256 chars)
     * @param bool $recordResult Adds the return value as "result"
     * @param bool $recordException Adds an "exception" event when the call throws
     */
    public function __construct(
        public ?string $spanName = null,
        public SpanKind $kind = SpanKind::Internal,
        public array $attributes = [],
        public bool $recordArgs = false,
        public bool $recordResult = false,
        public bool $recordException = true,
    ) {}
}
