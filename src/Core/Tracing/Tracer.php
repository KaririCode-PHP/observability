<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Contract\Span as SpanContract;
use KaririCode\Observability\Contract\Tracer as TracerContract;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\ValueObject\Resource;

/**
 * Starts the spans of a request or a job and links each one to its parent,
 * so a trace shows which call took the time; the ended spans that the
 * sampler keeps go to the exporter chain.
 *
 * Parent resolution order: the explicit parent (a span, or a SpanContext
 * extracted from headers), the innermost active span, then a SpanContext
 * a propagator stored in the ContextStorage. Without any of these the span
 * is a root and starts a new trace (OpenTelemetry Trace API), so workers
 * never merge unrelated requests into one trace.
 *
 * The active-span stack lives in the ContextStorage of kariricode/contract,
 * never on this object: one tracer serves every concurrent request of a
 * process, and each must see its own parent (Spec V4.3.3 §12). Spans end
 * in the fiber that started them.
 *
 * Unsampled spans become {@see NoopSpan}: valid IDs for propagation,
 * nothing recorded. Export failures are swallowed here — ending a span
 * never throws into application code (ADR-003).
 *
 * Preconditions: the ContextStorage is per execution context (a fiber
 * storage in a Swoole or ReactPHP worker); shutdown() is called once,
 * by the host.
 *
 * Thread-safety: one instance per process, shared by its fibers; the
 * per-request state lives in the ContextStorage.
 *
 * Side effects: startSpan() and ending a span write the ActiveSpans slot
 * of the current context; ending a sampled span may export a full batch.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Core\Exporter\NullExporter;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $exporter = new NullExporter();
 * $tracer = new Tracer($exporter, new TracerOptions(batchSize: 2));
 *
 * $checkout = $tracer->startSpan('orders.checkout');
 * $charge = $tracer->startSpan('payment.charge', SpanKind::Client);
 * $charge->end();
 * $checkout->end();
 *
 * assert($charge->traceId === $checkout->traceId && $charge->parentSpanId === $checkout->spanId);
 * assert($exporter->exportCount() === 1);
 * ```
 *
 * References: ADR-002, ADR-003, ADR-012, ADR-016, SPEC-001 §5.
 *
 * @api
 */
final class Tracer implements TracerContract
{
    /** @var list<Span> Ended spans awaiting export — a process-level buffer, not request state */
    private array $finishedSpans = [];

    public readonly Sampler $sampler;

    public readonly ?Resource $resource;

    private readonly int $batchSize;

    private readonly Clock $clock;

    private readonly ContextStorage $context;

    private readonly IdGenerator $ids;

    private readonly SpanOptions $spanOptions;

    public function __construct(
        private readonly ?Exporter $exporter = null,
        ?TracerOptions $options = null,
        ?ContextStorage $contextStorage = null,
        ?Clock $clock = null,
    ) {
        $options ??= new TracerOptions();
        $this->sampler = $options->sampler;
        $this->resource = $options->resource;
        $this->batchSize = $options->batchSize;
        $this->ids = $options->ids;
        $this->clock = $clock ?? new SystemClock();
        $this->context = $contextStorage ?? new FiberContextStorage();
        $this->spanOptions = new SpanOptions(limits: $options->spanLimits, clock: $this->clock, onEnd: $this->onSpanEnd(...));
    }

    #[\Override]
    public function startSpan(
        string $name,
        SpanKind $kind = SpanKind::Internal,
        SpanContract|SpanContext|null $parent = null,
    ): SpanContract {
        $active = $this->activeSpans();
        $parentContext = $this->resolveParentContext($parent, $active);
        $traceId = $parentContext->traceId ?? $this->ids->traceId();
        $samplingResult = $this->sampler->shouldSample(traceId: $traceId, name: $name, kind: $kind, parentContext: $parentContext);

        $context = new SpanContext(
            traceId: $traceId,
            spanId: $this->ids->spanId(),
            parentSpanId: $parentContext?->spanId,
            traceFlags: $samplingResult->isSampled() ? 1 : 0,
            traceState: $parentContext->traceState ?? '',
        );

        if ($samplingResult->isRecording()) {
            $span = new Span(spanContext: $context, name: $name, kind: $kind, options: $this->spanOptions);
            foreach ($samplingResult->attributes as $key => $value) {
                $span->setAttribute($key, $value);
            }
        } else {
            $span = new NoopSpan(spanContext: $context, name: $name, kind: $kind, onEnd: $this->release(...));
        }

        $this->context->store(ActiveSpans::class, $active->with($span));

        return $span;
    }

    #[\Override]
    public function activeSpan(): ?SpanContract
    {
        return $this->activeSpans()->current();
    }

    #[\Override]
    public function flush(): void
    {
        $this->exportFinished();

        try {
            $this->exporter?->flush();
        } catch (\Throwable) {
            // Fail-open: telemetry never breaks the application (ADR-003)
        }
    }

    public function shutdown(): void
    {
        $this->flush();

        try {
            $this->exporter?->shutdown();
        } catch (\Throwable) {
            // Fail-open on shutdown as well
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function activeSpans(): ActiveSpans
    {
        return $this->context->find(ActiveSpans::class) ?? new ActiveSpans();
    }

    private function onSpanEnd(Span $span): void
    {
        $this->release($span);

        if ($this->exporter === null || !$span->spanContext->isSampled()) {
            return; // Nothing would ever drain the buffer
        }

        $this->finishedSpans[] = $span;

        if (count($this->finishedSpans) >= $this->batchSize) {
            $this->exportFinished();
        }
    }

    private function release(SpanContract $span): void
    {
        $active = $this->context->find(ActiveSpans::class);

        if ($active !== null) {
            $this->context->store(ActiveSpans::class, $active->without($span));
        }
    }

    private function exportFinished(): void
    {
        if ($this->finishedSpans === [] || $this->exporter === null) {
            return;
        }

        $batch = $this->finishedSpans;
        $this->finishedSpans = [];

        try {
            $this->exporter->export($batch);
        } catch (\Throwable) {
            // Fail-open: export problems never surface from Span::end()
        }
    }

    private function resolveParentContext(SpanContract|SpanContext|null $parent, ActiveSpans $active): ?SpanContext
    {
        return match (true) {
            $parent instanceof SpanContext => $parent,
            $parent instanceof SpanContract => $parent->spanContext,
            default => $active->current()->spanContext ?? $this->context->find(SpanContext::class),
        };
    }
}
