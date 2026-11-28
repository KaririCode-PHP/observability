<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

/**
 * Guards against unbounded span growth from runaway attribute/event accumulation.
 *
 * Defaults follow OpenTelemetry SDK specification limits.
 * Excess attributes/events are silently dropped (no exception).
 */
final readonly class SpanLimits
{
    public function __construct(
        public int $maxAttributes = 128,
        public int $maxEvents = 128,
        public int $maxAttributeValueLength = 1024,
        public int $maxLinks = 128,
    ) {}

    public static function unlimited(): self
    {
        return new self(PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX);
    }
}
