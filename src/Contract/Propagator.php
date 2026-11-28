<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Tracing\SpanContext;

/**
 * Injects and extracts trace context across process boundaries.
 *
 * Implementations handle specific wire formats (W3C, B3, Jaeger).
 * The carrier is a key-value map representing transport headers.
 */
interface Propagator
{
    /**
     * @param array<string, string> $carrier
     * @return array<string, string> Carrier with injected headers.
     */
    public function inject(SpanContext $context, array $carrier = []): array;

    /** @param array<string, string> $carrier */
    public function extract(array $carrier): ?SpanContext;
}
