<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tracing;

use Random\Randomizer;

/**
 * W3C trace and span IDs from an injectable Randomizer.
 *
 * The default engine is cryptographically secure, so IDs stay unguessable;
 * tests pass a seeded engine to get repeatable IDs (Spec V4.3.3 §19.2). An
 * all-zero ID is invalid in W3C Trace Context and is drawn again.
 *
 * Example: `new IdGenerator(new Randomizer(new Mt19937(42)))`.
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
