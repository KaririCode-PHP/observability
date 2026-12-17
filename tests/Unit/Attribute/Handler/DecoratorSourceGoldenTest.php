<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute\Handler;

use KaririCode\Observability\Attribute\Handler\DecoratorSourceGenerator;
use KaririCode\Observability\Tests\Fixture\Decorator\Checkout;
use KaririCode\Observability\Tests\Fixture\Decorator\CheckoutService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Characterization test: the generated decorator source is pinned byte for
 * byte (tests/Fixture/Decorator/checkout-decorator.golden). Regenerate the
 * golden file only for an intended change of the generated code.
 */
final class DecoratorSourceGoldenTest extends TestCase
{
    #[Test]
    public function generatedSourceMatchesTheGoldenFile(): void
    {
        $generated = new DecoratorSourceGenerator()->generate(Checkout::class, CheckoutService::class, ['pay', 'total']);

        self::assertSame((string) file_get_contents(__DIR__ . '/../../../Fixture/Decorator/checkout-decorator.golden'), $generated->source);
        self::assertMatchesRegularExpression('/^KaririCode\\\\Observability\\\\Generated\\\\CheckoutDecorator_[0-9a-f]{16}$/', $generated->className);
    }
}
