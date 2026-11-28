<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Tracing\SpanContext;

/**
 * Unified facade spanning the three observability pillars.
 *
 * Single entry point for logs, metrics, and traces with automatic
 * cross-pillar correlation via shared trace context.
 *
 * ARFA 1.3 P5 (Continuous Observability): every operation in the system
 * has both a trace and metrics. This interface makes that trivial
 * by exposing all three pillars through one dependency.
 */
interface Observability
{
    // ── Logging ──────────────────────────────────────────────────────────
    /** @param array<string, mixed> $context */
    public function log(LogLevel $level, string $message, array $context = []): void;

    // ── Metrics ──────────────────────────────────────────────────────────
    /** @param array<string, string> $labels */
    public function increment(string $metric, float $value = 1.0, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function gauge(string $metric, float $value, array $labels = []): void;

    /** @param array<string, string> $labels */
    public function histogram(string $metric, float $value, array $labels = []): void;

    // ── Tracing ──────────────────────────────────────────────────────────
    public function startSpan(
        string $name,
        SpanKind $kind = SpanKind::Internal,
        Span|SpanContext|null $parent = null,
    ): Span;

    public function activeSpan(): ?Span;

    // ── Lifecycle ────────────────────────────────────────────────────────
    public function flush(): void;

    public function shutdown(): void;
}
