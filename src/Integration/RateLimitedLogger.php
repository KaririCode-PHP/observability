<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Core\Logging\EntryRecorder;
use KaririCode\Observability\Core\Logging\WrittenEntry;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Caps the volume of lines below Error, so a log storm cannot saturate the
 * sink; Error and more severe levels always pass.
 *
 * With a RateLimiter of kariricode/contract 2.10 (kariricode/rate-limiter
 * implements it) the decision is shared across processes under the key
 * `observability.log`. Without one, a token bucket in this process applies
 * the LogRate. A limiter that throws lets the line through: limiting logs
 * is not a security decision, and silence would hide the failure.
 *
 * Preconditions: the LogRate is positive; a shared limiter has the
 * `observability.log` key configured.
 *
 * Thread-safety: the built-in bucket is per instance and per process; the
 * injected limiter decides with whatever scope it has.
 *
 * Side effects: counts every dropped line in $droppedCount.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\LogRate;
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Integration\RateLimitedLogger;
 *
 * $handler = new NullHandler(capture: true);
 * $structured = new StructuredLogger();
 * $structured->addHandler($handler);
 * $rate = new LogRate(perSecond: 1.0, burst: 1.0);
 * $logger = new RateLimitedLogger($structured, rate: $rate, clock: new FrozenClock());
 *
 * $logger->info('retry 1');
 * $logger->info('retry 2');          // over the rate: dropped
 * $logger->error('retries exhausted');   // Error and above always pass
 *
 * assert(count($handler->captured()) === 2 && $logger->droppedCount === 1);
 * ```
 *
 * References: ADR-013; kariricode/contract 2.10 SPEC §8.4.
 *
 * @api
 */
final class RateLimitedLogger implements EntryRecorder
{
    public const string LIMITER_KEY = 'observability.log';

    public private(set) int $droppedCount = 0;

    private float $tokens;

    private int $lastRefillNs;

    private readonly LogRate $rate;

    private readonly Clock $clock;

    public function __construct(
        private readonly Logger $delegate,
        private readonly ?RateLimiter $rateLimiter = null,
        ?LogRate $rate = null,
        ?Clock $clock = null,
    ) {
        $this->rate = $rate ?? new LogRate();
        $this->clock = $clock ?? new SystemClock();
        $this->tokens = $this->rate->burst;
        $this->lastRefillNs = $this->clock->nanotime();
    }

    #[\Override]
    public function log(LogLevel $level, string $message, array $context = []): void
    {
        if ($this->passes($level)) {
            $this->delegate->log(level: $level, message: $message, context: $context);
        }
    }

    /**
     * @internal
     */
    #[\Override]
    public function record(LogLevel $level, string $message, array $context = []): ?LogEntry
    {
        return $this->passes($level)
            ? WrittenEntry::by(logger: $this->delegate, level: $level, message: $message, context: $context)
            : null;
    }

    #[\Override]
    public function emergency(string $message, array $context = []): void
    {
        $this->delegate->emergency($message, $context);
    }

    #[\Override]
    public function alert(string $message, array $context = []): void
    {
        $this->delegate->alert($message, $context);
    }

    #[\Override]
    public function critical(string $message, array $context = []): void
    {
        $this->delegate->critical($message, $context);
    }

    #[\Override]
    public function error(string $message, array $context = []): void
    {
        $this->delegate->error($message, $context);
    }

    #[\Override]
    public function warning(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Warning, message: $message, context: $context);
    }

    #[\Override]
    public function notice(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Notice, message: $message, context: $context);
    }

    #[\Override]
    public function info(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Info, message: $message, context: $context);
    }

    #[\Override]
    public function debug(string $message, array $context = []): void
    {
        $this->log(level: LogLevel::Debug, message: $message, context: $context);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function passes(LogLevel $level): bool
    {
        return $level->severity() <= LogLevel::Error->severity() || $this->acquire();
    }

    private function acquire(): bool
    {
        $granted = $this->rateLimiter === null ? $this->takeToken() : self::ask($this->rateLimiter);

        if (!$granted) {
            $this->droppedCount++;
        }

        return $granted;
    }

    private static function ask(RateLimiter $limiter): bool
    {
        try {
            return $limiter->attempt(self::LIMITER_KEY)->allowed;
        } catch (\Throwable) {
            return true; // Fail open: a broken limiter must not silence logs
        }
    }

    private function takeToken(): bool
    {
        $now = $this->clock->nanotime();
        $elapsedSeconds = (float) ($now - $this->lastRefillNs) / 1e9;
        $this->tokens = min($this->rate->burst, $this->tokens + $elapsedSeconds * $this->rate->perSecond);
        $this->lastRefillNs = $now;

        if ($this->tokens < 1.0) {
            return false;
        }

        $this->tokens -= 1.0;

        return true;
    }
}
