<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Exception\InvalidSettingException;
use Random\Randomizer;

/**
 * Built-in RetryPolicy of the batch exporters: retries every failure up to
 * maxRetries times, waiting baseDelayMs × 2^(attempt−1) ± 25 %, capped at
 * maxDelayMs.
 *
 * It applies only when no RetryPolicy of kariricode/contract 2.10 is
 * injected; kariricode/async-primitives' JitteredBackoff replaces it
 * without any change to the exporters. `$attempt` counts the calls already
 * made, all failed (contract semantics).
 *
 * Preconditions: maxRetries ≥ 0, baseDelayMs ≥ 0, maxDelayMs ≥ baseDelayMs,
 * else InvalidSettingException.
 *
 * Thread-safety: immutable; the jitter comes from the injected Randomizer.
 *
 * Side effects: none; the caller sleeps.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
 *
 * $policy = new ExponentialBackoffPolicy(maxRetries: 3, baseDelayMs: 100);
 * $error = new \RuntimeException('collector timeout');
 *
 * $delay = $policy->delayMilliseconds($error, 3);
 *
 * assert($delay >= 300 && $delay <= 500);   // 400 ms, plus or minus 25 %
 * assert($policy->shouldRetry($error, 3) && !$policy->shouldRetry($error, 4));
 * ```
 *
 * References: Brooker, "Exponential Backoff And Jitter" (AWS, 2015); ADR-013.
 *
 * @api
 */
final readonly class ExponentialBackoffPolicy implements RetryPolicy
{
    public function __construct(
        private int $maxRetries = 2,
        private int $baseDelayMs = 10,
        private int $maxDelayMs = 10_000,
        private Randomizer $randomizer = new Randomizer(),
    ) {
        if ($maxRetries < 0 || $baseDelayMs < 0 || $maxDelayMs < $baseDelayMs) {
            throw InvalidSettingException::outOfRange('retry policy');
        }
    }

    #[\Override]
    public function shouldRetry(\Throwable $error, int $attempt): bool
    {
        return $attempt <= $this->maxRetries;
    }

    #[\Override]
    public function delayMilliseconds(\Throwable $error, int $attempt): int
    {
        $delay = min($this->maxDelayMs, $this->baseDelayMs * (1 << min(30, max(0, $attempt - 1))));
        $jitter = (int) round((float) $delay * 0.25 * ($this->randomizer->nextFloat() * 2.0 - 1.0));

        return max(0, $delay + $jitter);
    }
}
