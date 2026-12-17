<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use PHPUnit\Framework\TestCase;

/** OpenTelemetry Trace API, "Set Status": Unset is ignored, Ok is final, descriptions only for Error. */
final class SpanStatusSemanticsTest extends TestCase
{
    public function testNewSpanIsUnset(): void
    {
        self::assertSame(SpanStatus::Unset, $this->span()->status);
    }

    public function testSettingUnsetIsIgnored(): void
    {
        $span = $this->span()->setStatus(SpanStatus::Error, 'db down');
        $span->setStatus(SpanStatus::Unset);

        self::assertSame(SpanStatus::Error, $this->statusOf($span));
    }

    public function testOkIsFinal(): void
    {
        $span = $this->span()->setStatus(SpanStatus::Ok);
        $span->setStatus(SpanStatus::Error, 'too late');

        self::assertSame(SpanStatus::Ok, $this->statusOf($span));
    }

    public function testErrorKeepsItsDescriptionAndOkDropsIt(): void
    {
        $failed = $this->span();
        $failed->setStatus(SpanStatus::Error, 'timeout');
        self::assertSame('timeout', $failed->statusDescription);

        $recovered = $this->span();
        $recovered->setStatus(SpanStatus::Error, 'timeout');
        $recovered->setStatus(SpanStatus::Ok, 'ignored');
        self::assertSame(SpanStatus::Ok, $recovered->status);
        self::assertSame('', $recovered->statusDescription);
    }

    public function testStatusIsFrozenAfterEnd(): void
    {
        $span = $this->span();
        $span->end();
        $span->setStatus(SpanStatus::Error, 'after end');

        self::assertSame(SpanStatus::Unset, $span->status);
    }

    private function span(): SpanImpl
    {
        return new SpanImpl(SpanContext::create(), 'operation', SpanKind::Internal);
    }

    private function statusOf(object $span): SpanStatus
    {
        if (!$span instanceof SpanImpl) {
            self::fail('SpanImpl expected');
        }

        return $span->status;
    }
}
