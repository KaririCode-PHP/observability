<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\MetricCollector;

/**
 * Observability bridge for kariricode/cache.
 *
 * Wraps cache operations to record hit/miss ratios, latency,
 * and eviction counts without modifying the cache component itself.
 * Injected via DI as a decorator or listener.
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
        return $pos !== false ? substr($key, 0, $pos) : 'default';
    }
}
