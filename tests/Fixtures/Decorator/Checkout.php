<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

/** Covers the signature shapes the generator must reproduce. */
interface Checkout
{
    public function pay(string $orderId, float $amount, Currency $currency = Currency::Brl): string;

    public function total(int ...$cents): int;

    public function note(?string $text = null): ?string;

    public function normalize(string &$value): void;

    public function refund(string $orderId): never;

    public function reset(): void;

    public function fluent(): self;

    public function identify(int|string $id): int|string;

    /**
     * @param array<string, int> $tags
     * @return array<string, int>
     */
    public function tags(array $tags = ['priority' => 1]): array;

    public static function version(): string;
}
