<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute;

use KaririCode\Observability\Enum\SpanKind;

/**
 * Meta-attribute combining all three observability pillars.
 *
 * Equivalent to annotating a method with #[Traced], #[Metered],
 * and #[Logged] simultaneously. Use for high-value operations
 * where full observability is desired with minimal annotation.
 *
 * ```php
 * class PaymentGateway
 * {
 *     #[Observable(spanName: 'payment.charge', metricName: 'payments')]
 *     public function charge(Money $amount): Receipt { ... }
 * }
 * ```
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
