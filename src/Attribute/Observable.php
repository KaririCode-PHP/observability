<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Enum\SpanKind;

/**
 * Meta-attribute for the three pillars at once: equivalent to #[Traced],
 * #[Metered] and #[Logged] on the same method, for high-value operations
 * that should be fully observable with one annotation.
 *
 * toTraced(), toMetered() and toLogged() give the three attributes it
 * stands for; ServiceInstrumentor uses them when it scans the method.
 *
 * Preconditions: recordArgs and recordResult follow the rules of #[Traced]
 * and #[Logged]: only for values that hold no secrets.
 *
 * Thread-safety: an attribute; immutable.
 *
 * Side effects: none by itself; ServiceInstrumentor reads it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Observable;
 *
 * final class Gateway
 * {
 *     #[Observable(spanName: 'payment.charge', metricName: 'payments')]
 *     public function charge(int $cents): void {}
 * }
 *
 * $metadata = (new ServiceInstrumentor())->scan(Gateway::class)['charge'];
 *
 * assert($metadata->isTraced() && $metadata->isMetered() && $metadata->isLogged());
 * assert($metadata->traced?->spanName === 'payment.charge');
 * assert($metadata->metered?->metricName === 'payments');
 * ```
 *
 * References: ADR-004; SPEC-001 §10.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Observable
{
    /**
     * @param array<string, string|int|float|bool> $attributes
     * @param array<string, string> $labels
     */
    public function __construct(
        public ?string $spanName = null,
        public ?string $metricName = null,
        public SpanKind $kind = SpanKind::Internal,
        public array $attributes = [],
        public array $labels = [],
        public bool $recordArgs = false,
        public bool $recordResult = false,
    ) {}

    public function toTraced(): Traced
    {
        return new Traced(
            spanName: $this->spanName,
            kind: $this->kind,
            attributes: $this->attributes,
            recordArgs: $this->recordArgs,
            recordResult: $this->recordResult,
        );
    }

    public function toMetered(): Metered
    {
        return new Metered(
            metricName: $this->metricName,
            labels: $this->labels,
        );
    }

    public function toLogged(): Logged
    {
        return new Logged(
            logArgs: $this->recordArgs,
            logResult: $this->recordResult,
        );
    }
}
