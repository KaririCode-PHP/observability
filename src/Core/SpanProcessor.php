<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Tracing\SpanImpl;
use Random\Randomizer;

/**
 * Pipeline that processes finished spans before export.
 *
 * Processors can filter, enrich, or sample spans. They execute
 * in registration order. If any processor returns false, the span
 * is dropped (not exported).
 */
final class SpanProcessor
{
    /** @var list<callable(SpanImpl): bool> */
    private array $processors = [];

    public function __construct(
        private readonly ?Exporter $exporter = null,
    ) {}

    /**
     * @param callable(SpanImpl): bool $processor Returns false to drop the span.
     */
    public function addProcessor(callable $processor): void
    {
        $this->processors[] = $processor;
    }

    public function process(SpanImpl $span): void
    {
        foreach ($this->processors as $processor) {
            if (!$processor($span)) {
                return; // Span dropped by processor
            }
        }

        $this->exporter?->export([$span]);
    }

    /**
     * Sampling processor: keeps 100% of error spans, samples normal spans.
     *
     * @param float $sampleRate 0.0–1.0 for non-error spans.
     */
    public static function sampler(float $sampleRate = 0.1, Randomizer $randomizer = new Randomizer()): callable
    {
        return static function (SpanImpl $span) use ($sampleRate, $randomizer): bool {
            if ($span->status === SpanStatus::Error) {
                return true; // Always keep error spans
            }

            return $randomizer->nextFloat() < $sampleRate;
        };
    }

    /**
     * Duration filter: keeps only spans exceeding a threshold.
     */
    public static function durationFilter(int $minDurationMs): callable
    {
        $minNs = $minDurationMs * 1_000_000;

        return static function (SpanImpl $span) use ($minNs): bool {
            return $span->durationNanoseconds() >= $minNs;
        };
    }
}
