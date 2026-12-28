<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use Random\Randomizer;

/**
 * W3C trace and span IDs from an injectable Randomizer.
 *
 * The default engine is cryptographically secure, so IDs stay unguessable;
 * tests pass a seeded engine to get repeatable IDs (Spec V4.3.3 §19.2). An
 * all-zero ID is invalid in W3C Trace Context and is drawn again.
 *
 * Preconditions: a seeded engine is for tests only: its IDs are
 * predictable.
 *
 * Thread-safety: one generator may serve every fiber of a process; the
 * engine's state advances with each ID.
 *
 * Side effects: consumes randomness from the engine.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Tracing\IdGenerator;
 * use Random\Engine\Mt19937;
 * use Random\Randomizer;
 *
 * $ids = new IdGenerator(new Randomizer(new Mt19937(42)));
 * $same = new IdGenerator(new Randomizer(new Mt19937(42)));
 *
 * $traceId = $ids->traceId();
 *
 * assert(strlen($traceId) === 32 && $traceId === $same->traceId());
 * assert(strlen($ids->spanId()) === 16);
 * ```
 *
 * References: W3C Trace Context Level 1 §3.2.2.3 (trace-id), §3.2.2.4
 * (parent-id).
 *
 * @api
 */
final readonly class IdGenerator
{
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
    ) {}

    public function traceId(): string
    {
        do {
            $raw = $this->randomizer->getBytes(16);
        } while (ltrim($raw, "\0") === '');

        return bin2hex($raw);
    }

    public function spanId(): string
    {
        do {
            $raw = $this->randomizer->getBytes(8);
        } while (ltrim($raw, "\0") === '');

        return bin2hex($raw);
    }
}
