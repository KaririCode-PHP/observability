<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Attribute;

use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Observable;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;

/** One method per attribute combination, plus an undecorated and a static method. */
final class StubService
{
    #[Traced(spanName: 'order.process', kind: SpanKind::Server)]
    public function processOrder(string $orderId): string
    {
        return "processed:{$orderId}";
    }

    #[Metered(metricName: 'payments', labels: ['gateway' => 'stripe'])]
    public function chargePayment(float $amount): bool
    {
        return $amount > 0;
    }

    #[Logged(entryLevel: LogLevel::Info, logArgs: true)]
    public function audit(string $action): string
    {
        return "audited:{$action}";
    }

    #[Observable(spanName: 'order.cancel', metricName: 'cancellations')]
    public function cancelOrder(string $orderId): string
    {
        return "cancelled:{$orderId}";
    }

    #[Traced]
    #[Metered]
    public function multiAnnotated(string $input): string
    {
        return strtoupper($input);
    }

    public function plainMethod(): int
    {
        return 42;
    }

    #[Traced]
    public static function staticHelper(): string
    {
        return 'static';
    }
}
