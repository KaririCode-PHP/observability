<?php

declare(strict_types=1);

namespace KaririCode\Observability\Event;

use KaririCode\Observability\Enum\SpanKind;

/**
 * Emitted when a new trace span is started.
 *
 * Listeners can use this to decorate the span with additional
 * attributes, inject correlation headers, or start dependent timers.
 */
final readonly class SpanStartedEvent
{
    public function __construct(
        public string $traceId,
        public string $spanId,
        public string $name,
        public SpanKind $kind,
        public ?string $parentSpanId = null,
    ) {}
}
