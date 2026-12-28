<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\CircuitState;
use KaririCode\Observability\Exception\ExportFailedException;

/**
 * Stops exporting to a backend that keeps failing, so a dead collector
 * costs one fast `false` per batch instead of one timeout.
 *
 * With a CircuitBreaker of kariricode/contract 2.9 (kariricode/circuit-breaker
 * implements it) every export and flush runs through execute(): a false
 * return becomes an ExportFailedException the breaker counts, and a rejection
 * (CallNotPermittedException) drops the batch. Without one, a built-in
 * breaker applies BreakerThresholds: Closed → Open after N consecutive
 * failures → HalfOpen after the cooldown → one probe. Time comes from the
 * injected Clock. Either way export failures never reach the caller (ADR-003).
 *
 * Preconditions: a shared CircuitBreaker is keyed for this backend only;
 * sharing one breaker between backends would open it for both.
 *
 * Thread-safety: the built-in breaker keeps its state per instance and per
 * process; the injected one decides with whatever scope it has.
 *
 * Side effects: calls the delegate; the built-in mode updates its counters.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\BreakerThresholds;
 * use KaririCode\Observability\Contract\Exporter;
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Enum\CircuitState;
 * use KaririCode\Observability\Integration\CircuitBreakingExporter;
 *
 * $dead = new class implements Exporter {
 *     public int $calls = 0;
 *     public function export(array $items): bool { ++$this->calls; return false; }
 *     public function flush(): bool { return false; }
 *     public function shutdown(): void {}
 * };
 * $clock = new FrozenClock();
 * $thresholds = new BreakerThresholds(failureThreshold: 1, cooldownSeconds: 60);
 * $exporter = new CircuitBreakingExporter($dead, thresholds: $thresholds, clock: $clock);
 *
 * $exporter->export(['span-1']);
 * $exporter->export(['span-2']);
 * assert($dead->calls === 1 && $exporter->state === CircuitState::Open);
 *
 * $clock->advanceNanos(60_000_000_000);
 * assert($exporter->state === CircuitState::HalfOpen);   // the next export probes the backend
 * ```
 *
 * References: ADR-005, ADR-013; kariricode/contract 2.10 SPEC §8.4.
 *
 * @api
 */
final class CircuitBreakingExporter implements Exporter
{
    public private(set) int $consecutiveFailures = 0;

    /** State of the built-in breaker; null when an ecosystem breaker decides. */
    public ?CircuitState $state {
        get {
            if ($this->circuitBreaker !== null) {
                return null;
            }

            if ($this->consecutiveFailures < $this->thresholds->failureThreshold) {
                return CircuitState::Closed;
            }

            return $this->clock->nanotime() - $this->openedAtNs >= $this->thresholds->cooldownSeconds * 1_000_000_000
                ? CircuitState::HalfOpen
                : CircuitState::Open;
        }
    }

    private int $openedAtNs = 0;

    private readonly BreakerThresholds $thresholds;

    private readonly Clock $clock;

    public function __construct(
        private readonly Exporter $delegate,
        private readonly ?CircuitBreaker $circuitBreaker = null,
        ?BreakerThresholds $thresholds = null,
        ?Clock $clock = null,
    ) {
        $this->thresholds = $thresholds ?? new BreakerThresholds();
        $this->clock = $clock ?? new SystemClock();
    }

    #[\Override]
    public function export(array $items): bool
    {
        if ($this->circuitBreaker !== null) {
            return $this->through($this->circuitBreaker, fn(): bool => $this->delegate->export($items));
        }

        if ($this->state === CircuitState::Open) {
            return false; // Fast-fail: no I/O against a known-dead backend
        }

        try {
            $exported = $this->delegate->export($items);
        } catch (\Throwable) {
            $exported = false;
        }

        if ($exported) {
            $this->consecutiveFailures = 0;
        } else {
            $this->recordFailure();
        }

        return $exported;
    }

    #[\Override]
    public function flush(): bool
    {
        if ($this->circuitBreaker !== null) {
            return $this->through($this->circuitBreaker, fn(): bool => $this->delegate->flush());
        }

        if ($this->state === CircuitState::Open) {
            return false;
        }

        try {
            return $this->delegate->flush();
        } catch (\Throwable) {
            return false;
        }
    }

    #[\Override]
    public function shutdown(): void
    {
        try {
            $this->delegate->shutdown();
        } catch (\Throwable) {
            // Fail-open: shutdown never throws into the application
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @param \Closure(): bool $operation */
    private function through(CircuitBreaker $breaker, \Closure $operation): bool
    {
        try {
            return $breaker->execute(
                fn(): bool => $operation() ?: throw ExportFailedException::reportedBy($this->delegate::class),
            );
        } catch (\Throwable) {
            return false; // Rejected by the breaker, or the export failed: drop the batch
        }
    }

    private function recordFailure(): void
    {
        $this->consecutiveFailures++;

        if ($this->consecutiveFailures >= $this->thresholds->failureThreshold) {
            $this->openedAtNs = $this->clock->nanotime(); // (Re)opens, also after a failed probe
        }
    }
}
