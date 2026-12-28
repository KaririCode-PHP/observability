<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Callable wrapper that traces, meters and logs one method as its
 * attributes (#[Traced], #[Metered], #[Logged]) describe.
 *
 * MethodMetadata says what to record; Telemetry says where. A pillar whose
 * attribute is absent, or whose service is null, is skipped. Telemetry
 * failures are swallowed, so the call never fails because of them; the
 * call's own exception is recorded and rethrown unchanged.
 *
 * Preconditions: recordArgs, logArgs, recordResult and logResult are only
 * enabled for values that hold no secrets: strings are recorded verbatim
 * (first 256 characters); objects by class name and arrays by size only.
 *
 * Thread-safety: immutable; each invocation keeps its timing locally.
 *
 * Side effects: per call, at most one span, three metric writes and two log
 * lines; the duration is read from Telemetry's clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\MethodMetadata;
 * use KaririCode\Observability\Attribute\InstrumentedCallable;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\Telemetry;
 *
 * $metadata = new MethodMetadata(
 *     'Cart', 'total', null, new Metered(metricName: 'cart_total'), null, 'cart.total',
 * );
 * $metrics = new MetricRegistry();
 * $total = new InstrumentedCallable(
 *     static fn(int ...$cents): int => array_sum($cents),
 *     $metadata,
 *     new Telemetry(metrics: $metrics),
 * );
 *
 * assert($total(250, 750) === 1000);
 * assert($metrics->collect()->counters['cart_total_total']->value() === 1.0);
 * ```
 *
 * References: ADR-004, ADR-016.
 *
 * @api
 */
final readonly class InstrumentedCallable
{
    public function __construct(
        private \Closure $callable,
        private MethodMetadata $metadata,
        private Telemetry $telemetry = new Telemetry(),
    ) {}

    public function __invoke(mixed ...$args): mixed
    {
        $span = $this->startSpan($args);
        $this->logEntry($args);
        $start = $this->telemetry->clock->nanotime();

        try {
            $result = ($this->callable)(...$args);
            if ($this->recordsResult()) {
                $this->guard(static fn() => $span?->setAttribute('result', self::describe($result)));
            }
            $this->recordMetrics($start, false);
            $this->logExit($result);

            return $result;
        } catch (\Throwable $exception) {
            $this->recordFailure($span, $exception);
            $this->recordMetrics($start, true);
            $this->logError($exception);

            throw $exception;
        } finally {
            $this->guard(static fn() => $span?->end());
        }
    }

    // ── Tracing ──────────────────────────────────────────────────────────

    /** @param array<array-key, mixed> $args */
    private function startSpan(array $args): ?Span
    {
        $traced = $this->metadata->traced;
        $tracer = $this->telemetry->tracer;
        if ($traced === null || $tracer === null) {
            return null;
        }

        try {
            $span = $tracer->startSpan($this->operation(), $traced->kind);
            foreach ($traced->attributes as $key => $value) {
                $span->setAttribute($key, $value);
            }
            if ($this->recordsArgs()) {
                foreach ($args as $index => $arg) {
                    $span->setAttribute("arg.{$index}", self::describe($arg));
                }
            }

            return $span;
        } catch (\Throwable) {
            return null; // Tracing failure must not block the call
        }
    }

    private function recordFailure(?Span $span, \Throwable $exception): void
    {
        $recordException = $this->metadata->traced->recordException ?? true;

        $this->guard(static function () use ($span, $exception, $recordException): void {
            $span?->setStatus(SpanStatus::Error, $exception->getMessage());
            if ($recordException) {
                $span?->recordException($exception);
            }
        });
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    private function recordMetrics(int $start, bool $failed): void
    {
        $metered = $this->metadata->metered;
        $metrics = $this->telemetry->metrics;
        if ($metered === null || $metrics === null) {
            return;
        }

        $name = $metered->metricName ?? $this->metadata->defaultSpanName;
        $elapsedMs = (float) ($this->telemetry->clock->nanotime() - $start) / 1e6;

        $this->guard(static function () use ($metrics, $metered, $name, $elapsedMs, $failed): void {
            $metrics->increment(name: "{$name}_total", value: 1.0, labels: $metered->labels);
            if ($metered->recordDuration) {
                $metrics->histogram(name: "{$name}_duration_ms", value: $elapsedMs, labels: $metered->labels);
            }
            if ($failed && $metered->recordErrors) {
                $metrics->increment(name: "{$name}_errors_total", value: 1.0, labels: $metered->labels);
            }
        });
    }

    // ── Logging ──────────────────────────────────────────────────────────

    /** @param array<array-key, mixed> $args */
    private function logEntry(array $args): void
    {
        $context = ['method' => $this->operation()];
        if ($this->recordsArgs()) {
            $context['args'] = array_map(self::describe(...), $args);
        }

        $this->log(level: $this->metadata->logged->entryLevel ?? LogLevel::Debug, message: "Entering {$this->operation()}", context: $context);
    }

    private function logExit(mixed $result): void
    {
        $context = ['method' => $this->operation()];
        if ($this->recordsResult()) {
            $context['result'] = self::describe($result);
        }

        $this->log(level: $this->metadata->logged->exitLevel ?? LogLevel::Debug, message: "Exiting {$this->operation()}", context: $context);
    }

    private function logError(\Throwable $exception): void
    {
        $this->log(level: $this->metadata->logged->errorLevel ?? LogLevel::Error, message: "Exception in {$this->operation()}: {$exception->getMessage()}", context: [
            'method'    => $this->operation(),
            'exception' => $exception::class,
            'message'   => $exception->getMessage(),
        ]);
    }

    /** @param array<string, mixed> $context */
    private function log(LogLevel $level, string $message, array $context): void
    {
        $logger = $this->telemetry->logger;
        if ($this->metadata->logged !== null && $logger !== null) {
            $this->guard(static fn() => $logger->log(level: $level, message: $message, context: $context));
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function recordsArgs(): bool
    {
        return ($this->metadata->traced->recordArgs ?? false) || ($this->metadata->logged->logArgs ?? false);
    }

    private function recordsResult(): bool
    {
        return ($this->metadata->traced->recordResult ?? false) || ($this->metadata->logged->logResult ?? false);
    }

    private function operation(): string
    {
        return $this->metadata->traced->spanName ?? $this->metadata->defaultSpanName;
    }

    /** @param \Closure(): mixed $sideEffect */
    private function guard(\Closure $sideEffect): void
    {
        try {
            $sideEffect();
        } catch (\Throwable) {
            // Fail-open: telemetry never breaks the instrumented call
        }
    }

    private static function describe(mixed $value): string
    {
        return match (true) {
            is_string($value)                => mb_substr(string: $value, start: 0, length: 256),
            is_bool($value)                  => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string) $value,
            $value === null                  => 'null',
            is_object($value)                => $value::class,
            is_array($value)                 => 'array(' . count($value) . ')',
            default                          => get_debug_type($value),
        };
    }
}
