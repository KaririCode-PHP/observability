<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Exporter;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Exception\ExportFailedException;

/**
 * Runs one export under a RetryPolicy, shared by the batch exporters.
 *
 * A false return and a Throwable both count as a failed attempt; the
 * policy decides whether to try again and how long to wait. The retrier
 * only waits — through the injected sleeper, so tests never sleep.
 *
 * Preconditions: the send closure is safe to call again after a failure
 * (an export of the same batch).
 *
 * Thread-safety: immutable; each run() keeps its attempt count locally.
 *
 * Side effects: calls the send closure up to the policy's limit and sleeps
 * between attempts.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
 * use KaririCode\Observability\Core\Exporter\ExportRetrier;
 *
 * $waits = [];
 * $retrier = new ExportRetrier(
 *     new ExponentialBackoffPolicy(maxRetries: 2),
 *     function (int $ms) use (&$waits): void { $waits[] = $ms; },
 * );
 *
 * $attempts = 0;
 * $sent = $retrier->run(function () use (&$attempts): bool { return ++$attempts === 2; }, 'otlp');
 *
 * assert($sent && $attempts === 2 && count($waits) === 1);
 * ```
 *
 * References: kariricode/contract 2.10 RetryPolicy; ADR-013.
 *
 * @api
 */
final readonly class ExportRetrier
{
    /** @param \Closure(int): void $sleep waits the given milliseconds */
    public function __construct(
        private RetryPolicy $policy,
        private \Closure $sleep,
    ) {}

    /** @return \Closure(int): void the real sleeper */
    public static function sleeping(): \Closure
    {
        return static function (int $milliseconds): void {
            usleep($milliseconds * 1000);
        };
    }

    /** @param \Closure(): bool $send */
    public function run(\Closure $send, string $exporter): bool
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                if ($send()) {
                    return true;
                }
                $error = ExportFailedException::reportedBy($exporter);
            } catch (\Throwable $thrown) {
                $error = $thrown;
            }

            if (!$this->policy->shouldRetry($error, $attempt)) {
                return false;
            }

            ($this->sleep)($this->policy->delayMilliseconds($error, $attempt));
        }
    }
}
