<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Processor;

use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Rate-limits repetitive log messages using a token bucket per message hash.
 *
 * High-severity logs (Error+) always pass through. Lower-severity logs
 * are throttled to maxPerSecond per unique message to prevent log
 * flooding from tight loops or retry storms. The least recently seen
 * message is forgotten past maxTrackedMessages, so memory stays bounded
 * in long-running workers.
 *
 * Preconditions: maxPerSecond > 0; messages carry their variable parts in
 * the context, or every line counts as a new message.
 *
 * Thread-safety: the buckets are per instance and per process.
 *
 * Side effects: updates the buckets; returns null for a dropped entry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Logging\Processor\SamplingProcessor;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $processor = new SamplingProcessor(maxPerSecond: 1.0, clock: new FrozenClock());
 * $entry = LogEntry::create(LogLevel::Info, 'cache miss');
 *
 * assert($processor->process($entry) === $entry);
 * assert($processor->process($entry) === null);   // same message, no token left
 *
 * $error = LogEntry::create(LogLevel::Error, 'cache miss');
 * assert($processor->process($error) === $error);
 * ```
 *
 * References: token bucket (Turner, 1986); SPEC-001 §7.
 *
 * @api
 */
final class SamplingProcessor implements LogProcessor
{
    /** @var array<string, array{tokens: float, lastRefill: float}> */
    private array $buckets = [];

    public function __construct(
        private readonly float $maxPerSecond = 10.0,
        private readonly LogLevel $alwaysPassLevel = LogLevel::Error,
        private readonly int $maxTrackedMessages = 10_000,
        private readonly Clock $clock = new SystemClock(),
    ) {}

    #[\Override]
    public function process(LogEntry $entry): ?LogEntry
    {
        if ($entry->level->isAtLeast($this->alwaysPassLevel)) {
            return $entry;
        }

        $fingerprint = md5($entry->message);
        $now = (float) $this->clock->nanotime() / 1e9;
        $bucket = $this->buckets[$fingerprint] ?? ['tokens' => $this->maxPerSecond, 'lastRefill' => $now];

        // Refill by elapsed time, then take one token if available
        $tokens = min($this->maxPerSecond, $bucket['tokens'] + ($now - $bucket['lastRefill']) * $this->maxPerSecond);
        $allowed = $tokens >= 1.0;

        // Re-insert so the map stays ordered by last use, then evict the
        // least recently used fingerprint: memory stays bounded in workers
        // that log many distinct messages.
        unset($this->buckets[$fingerprint]);
        $this->buckets[$fingerprint] = ['tokens' => $allowed ? $tokens - 1.0 : $tokens, 'lastRefill' => $now];
        if (count($this->buckets) > $this->maxTrackedMessages) {
            unset($this->buckets[array_key_first($this->buckets)]);
        }

        return $allowed ? $entry : null; // null drops the entry — rate exceeded
    }
}
