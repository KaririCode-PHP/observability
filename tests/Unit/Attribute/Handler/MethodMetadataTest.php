<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute\Handler;

use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MethodMetadataTest extends TestCase
{
    #[Test]
    public function qualifiedName(): void
    {
        $metadata = new MethodMetadata('App\\Service\\OrderService', 'process', null, null, null, 'order_service.process');

        self::assertSame('App\\Service\\OrderService::process', $metadata->qualifiedName());
    }

    #[Test]
    public function pillarFlagsFollowThePresentAttributes(): void
    {
        $traced = new MethodMetadata('X', 'm', new Traced(), null, null, 'x.m');
        $metered = new MethodMetadata('X', 'm', null, new Metered(), null, 'x.m');
        $logged = new MethodMetadata('X', 'm', null, null, new Logged(), 'x.m');

        self::assertSame([true, false, false], [$traced->isTraced(), $traced->isMetered(), $traced->isLogged()]);
        self::assertSame([false, true, false], [$metered->isTraced(), $metered->isMetered(), $metered->isLogged()]);
        self::assertSame([false, false, true], [$logged->isTraced(), $logged->isMetered(), $logged->isLogged()]);
    }
}
