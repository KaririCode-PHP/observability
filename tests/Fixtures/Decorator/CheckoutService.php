<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;

/** Its pay() default (Usd) differs from the interface's (Brl) on purpose. */
final class CheckoutService implements Checkout
{
    #[Traced(spanName: 'checkout.pay')]
    #[Metered(metricName: 'checkout_payments')]
    public function pay(string $orderId, float $amount, Currency $currency = Currency::Usd): string
    {
        return "{$orderId}:{$amount}:{$currency->name}";
    }

    #[Traced]
    public function total(int ...$cents): int
    {
        return array_sum($cents);
    }

    public function note(?string $text = null): ?string
    {
        return $text;
    }

    public function normalize(string &$value): void
    {
        $value = strtolower($value);
    }

    #[Traced(spanName: 'checkout.refund')]
    public function refund(string $orderId): never
    {
        throw new \DomainException("Refund of {$orderId} is not allowed");
    }

    #[Traced]
    public function reset(): void {}

    public function fluent(): self
    {
        return $this;
    }

    public function identify(int|string $id): int|string
    {
        return $id;
    }

    public function tags(array $tags = ['priority' => 1]): array
    {
        return $tags;
    }

    public static function version(): string
    {
        return '1.0';
    }
}
