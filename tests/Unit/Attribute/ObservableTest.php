<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute;

use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Observable;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ObservableTest extends TestCase
{
    #[Test]
    public function expandsToTraced(): void
    {
        $traced = new Observable(spanName: 'test', kind: SpanKind::Client, attributes: ['tier' => 'gold'], recordArgs: true)->toTraced();

        self::assertSame('test', $traced->spanName);
        self::assertSame(SpanKind::Client, $traced->kind);
        self::assertSame(['tier' => 'gold'], $traced->attributes);
        self::assertTrue($traced->recordArgs);
    }

    #[Test]
    public function expandsToMetered(): void
    {
        $metered = new Observable(metricName: 'ops', labels: ['env' => 'prod'])->toMetered();

        self::assertSame('ops', $metered->metricName);
        self::assertSame(['env' => 'prod'], $metered->labels);
    }

    #[Test]
    public function expandsToLogged(): void
    {
        $logged = new Observable(recordArgs: true, recordResult: true)->toLogged();

        self::assertTrue($logged->logArgs);
        self::assertTrue($logged->logResult);
    }

    #[Test]
    public function attributeDefaults(): void
    {
        $traced = new Traced();
        $metered = new Metered();
        $logged = new Logged();

        self::assertNull($traced->spanName);
        self::assertSame(SpanKind::Internal, $traced->kind);
        self::assertSame([false, false, true], [$traced->recordArgs, $traced->recordResult, $traced->recordException]);
        self::assertNull($metered->metricName);
        self::assertSame([true, true, [], []], [$metered->recordDuration, $metered->recordErrors, $metered->labels, $metered->buckets]);
        self::assertSame([LogLevel::Debug, LogLevel::Debug, LogLevel::Error], [$logged->entryLevel, $logged->exitLevel, $logged->errorLevel]);
        self::assertNull($logged->message);
    }
}
