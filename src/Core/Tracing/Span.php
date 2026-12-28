<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Tracing;

use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Span as SpanContract;
use KaririCode\Observability\Core\Redaction\Redactor;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

/**
 * Recording span: attributes, events and status accumulated between start
 * and end(), bounded by {@see SpanLimits}.
 *
 * Entity in the Spec V4.3.3 type taxonomy (E-008): state changes until
 * end(); afterwards every mutator is a no-op and the tracer takes the span
 * for export. Timestamps come from {@see Clock::nanotime()}, i.e. Unix-epoch
 * nanoseconds as OTLP requires.
 *
 * Attributes, events and the status description are redacted as they are
 * recorded, by name and by what they hold, so no exporter receives a secret
 * (ADR-025).
 *
 * Preconditions: attribute values are scalars; past the limits further
 * attributes, events and characters are dropped, not rejected.
 *
 * Thread-safety: owned by the fiber that started it; ending it releases
 * the onEnd callback, so an ended span carries no closure and serializes.
 *
 * Side effects: end() runs the onEnd callback once, which hands the span to
 * the span processor and the exporter chain.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\FrozenClock;
 * use KaririCode\Observability\Core\Tracing\Span;
 * use KaririCode\Observability\Core\Tracing\SpanContext;
 * use KaririCode\Observability\Core\Tracing\SpanOptions;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $clock = new FrozenClock();
 * $options = new SpanOptions(clock: $clock);
 * $span = new Span(SpanContext::create(), 'db.query', SpanKind::Client, $options);
 *
 * $span->setAttribute('db.system', 'postgresql');
 * $span->recordException(new \RuntimeException('deadlock'));
 * $clock->advanceNanos(2_000_000);
 * $span->end();
 *
 * assert($span->events[0]['name'] === 'exception' && $span->durationNanoseconds() === 2_000_000);
 * ```
 *
 * References: ADR-009, ADR-011, ADR-016, ADR-025; OpenTelemetry trace SDK (span
 * limits).
 *
 * @api
 */
final class Span implements SpanContract
{
    private bool $recording = true;
    public private(set) SpanStatus $status = SpanStatus::Unset;
    public private(set) string $statusDescription = '';
    public readonly int $startNano;
    public private(set) int $endNano = 0;

    /** @var array<string, string|int|float|bool> */
    public private(set) array $attributes = [];

    /** @var list<array{name: string, timestamp: int, attributes: array<string, string|int|float|bool>}> */
    public private(set) array $events = [];

    /** @var ?\Closure(Span): void */
    private ?\Closure $onEnd;

    private readonly SpanLimits $limits;
    private readonly Clock $clock;

    public function __construct(
        public readonly SpanContext $spanContext,
        public readonly string $name,
        public readonly SpanKind $kind,
        ?SpanOptions $options = null,
    ) {
        $options ??= new SpanOptions();
        $this->onEnd = $options->onEnd;
        $this->limits = $options->limits;
        $this->clock = $options->clock;
        $this->startNano = $this->clock->nanotime();
    }

    // ── Identity ─────────────────────────────────────────────────────────

    public string $traceId {
        get => $this->spanContext->traceId;
    }

    public string $spanId {
        get => $this->spanContext->spanId;
    }

    public ?string $parentSpanId {
        get => $this->spanContext->parentSpanId;
    }

    // ── Recording ────────────────────────────────────────────────────────

    #[\Override]
    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        if (!$this->recording) {
            return $this;
        }

        if (!isset($this->attributes[$key]) && count($this->attributes) >= $this->limits->maxAttributes) {
            return $this; // Limit reached — new keys are dropped
        }

        $value = new Redactor()->attribute($key, $value);

        if (is_string($value) && mb_strlen($value) > $this->limits->maxAttributeValueLength) {
            // Character cut: a byte cut can split a UTF-8 sequence and make
            // json_encode() reject the whole OTLP batch.
            $value = mb_substr(string: $value, start: 0, length: $this->limits->maxAttributeValueLength);
        }

        $this->attributes[$key] = $value;

        return $this;
    }

    /** @param array<string, string|int|float|bool> $attributes */
    #[\Override]
    public function addEvent(string $name, array $attributes = []): self
    {
        if (!$this->recording || count($this->events) >= $this->limits->maxEvents) {
            return $this;
        }

        $this->events[] = [
            'name'       => $name,
            'timestamp'  => $this->clock->nanotime(),
            'attributes' => self::redacted($attributes),
        ];

        return $this;
    }

    #[\Override]
    public function recordException(\Throwable $exception): self
    {
        return $this->addEvent('exception', [
            'exception.type'    => $exception::class,
            'exception.message' => $exception->getMessage(),
            'exception.code'    => (int) $exception->getCode(),
        ]);
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     *
     * @return array<string, string|int|float|bool>
     */
    private static function redacted(array $attributes): array
    {
        $redactor = new Redactor();
        // Not written into $attributes: an element that is a PHP reference is the caller's variable.
        $redacted = [];

        foreach ($attributes as $name => $value) {
            $redacted[$name] = $redactor->attribute($name, $value);
        }

        return $redacted;
    }

    /**
     * OpenTelemetry Trace API "Set Status": Unset is ignored, Ok is final,
     * and the description is kept only for Error.
     */
    #[\Override]
    public function setStatus(SpanStatus $status, string $description = ''): self
    {
        if (!$this->recording || $status === SpanStatus::Unset || $this->status === SpanStatus::Ok) {
            return $this;
        }

        $this->status = $status;
        $this->statusDescription = $status === SpanStatus::Error ? new Redactor()->text($description) : '';

        return $this;
    }

    #[\Override]
    public function end(): void
    {
        if (!$this->recording) {
            return;
        }

        $this->endNano = $this->clock->nanotime();
        $this->recording = false;

        // Released before the callback: an ended span carries no closure,
        // so exporters may serialize it (QueueExporter).
        $onEnd = $this->onEnd;
        $this->onEnd = null;

        if ($onEnd !== null) {
            $onEnd($this);
        }
    }

    #[\Override]
    public function isRecording(): bool
    {
        return $this->recording;
    }

    #[\Override]
    public function durationNanoseconds(): int
    {
        return ($this->endNano > 0 ? $this->endNano : $this->clock->nanotime()) - $this->startNano;
    }
}
