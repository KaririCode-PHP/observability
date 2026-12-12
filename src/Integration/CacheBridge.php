<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\MetricCollector;

/**
 * Turns the cache events of kariricode/cache into metrics: hits, misses,
 * latency and evictions, without the cache depending on observability.
 *
 * Hits and misses are labelled by key prefix, the part before the first
 * colon, so a label never carries a whole key (unbounded cardinality, and
 * possibly user data).
 *
 * Preconditions: keys follow the `prefix:rest` convention; a key without a
 * colon is labelled `default`.
 *
 * Thread-safety: stateless; the collector serializes the writes.
 *
 * Side effects: one metric write per call (cache.hits, cache.misses,
 * cache.latency_ms, cache.evictions).
 *
 * Example:
 *
 *     $bridge = new CacheBridge($metrics);
 *     $bridge->recordHit('user:42');
 *     $bridge->recordLatency(0.8);
 *
 * References: ADR-007; SPEC-001 §11.
 *
 * @internal
 */
final class CacheBridge
{
    public function __construct(
        private readonly MetricCollector $metrics,
    ) {}

    public function recordHit(string $key): void
    {
        $this->metrics->increment('cache.hits', labels: ['key_prefix' => $this->extractPrefix($key)]);
    }

    public function recordMiss(string $key): void
    {
        $this->metrics->increment('cache.misses', labels: ['key_prefix' => $this->extractPrefix($key)]);
    }

    public function recordLatency(float $durationMs): void
    {
        $this->metrics->histogram('cache.latency_ms', $durationMs);
    }

    public function recordEviction(string $policy): void
    {
        $this->metrics->increment('cache.evictions', labels: ['policy' => $policy]);
    }

    private function extractPrefix(string $key): string
    {
        $pos = strpos($key, ':');
        return $pos !== false ? substr(string: $key, offset: 0, length: $pos) : 'default';
    }
}
