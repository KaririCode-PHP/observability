<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanStatus;
use Random\Randomizer;

/**
 * Pipeline for finished spans before export: each processor may filter,
 * enrich or sample, in registration order; one that returns false drops
 * the span.
 *
 * Two stock processors cover the usual tail decisions: sampler() keeps
 * every Error span and a share of the rest; durationFilter() keeps spans
 * at least as long as a threshold.
 *
 * Preconditions: processors are fast and do not throw; they run in the
 * call that ended the span.
 *
 * Thread-safety: processors are registered at boot; process() keeps no
 * state of its own.
 *
 * Side effects: exports each span that passes, through the exporter.
 *
 * Example:
 *
 *     $processor = new SpanProcessor($exporter);
 *     $processor->addProcessor(SpanProcessor::durationFilter(minDurationMs: 50));
 *
 * References: ADR-003; OpenTelemetry trace SDK, span processor.
 *
 * @internal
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
