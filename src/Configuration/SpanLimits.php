<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

/**
 * Bounds what one span may accumulate, so a runaway loop cannot grow a
 * span without limit.
 *
 * Defaults follow the OpenTelemetry SDK limits. Past a limit, new
 * attributes and events are dropped and long string values are cut by
 * characters (never bytes, which could split a UTF-8 sequence); nothing
 * throws.
 *
 * Preconditions: every limit ≥ 0, which the constructor does not check;
 * unlimited() is for tests and trusted batch jobs only.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `new TracerOptions(spanLimits: new SpanLimits(maxAttributes: 64))`.
 *
 * References: OpenTelemetry trace SDK, span limits; ADR-016.
 *
 * @api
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
        return new self(maxAttributes: PHP_INT_MAX, maxEvents: PHP_INT_MAX, maxAttributeValueLength: PHP_INT_MAX, maxLinks: PHP_INT_MAX);
    }
}
