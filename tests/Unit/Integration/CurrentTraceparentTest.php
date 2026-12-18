<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Integration\CurrentTraceparent;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrentTraceparent::class)]
final class CurrentTraceparentTest extends TestCase
{
    #[Test]
    public function itIsNullWithNoActiveSpan(): void
    {
        self::assertNull(new CurrentTraceparent(new ObservabilityServiceProvider()->tracerFactory())());
    }

    #[Test]
    public function itIsTheTraceparentOfTheActiveSpan(): void
    {
        $tracer = new ObservabilityServiceProvider()->tracerFactory();
        $span = $tracer->startSpan('checkout');

        try {
            $traceparent = new CurrentTraceparent($tracer)();
        } finally {
            $span->end();
        }

        self::assertSame($span->spanContext->toTraceparent(), $traceparent);
        self::assertMatchesRegularExpression('/\A00-' . $span->traceId . '-' . $span->spanId . '-0[01]\z/', (string) $traceparent);
    }
}
