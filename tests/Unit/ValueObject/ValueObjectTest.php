<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\ValueObject;

use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\Exception\InvalidTraceContextException;
use KaririCode\Observability\ValueObject\LogEntry;
use KaririCode\Observability\ValueObject\MetricPoint;
use KaririCode\Observability\ValueObject\TraceId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    // ── TraceId ──────────────────────────────────────────────────────────

    #[Test]
    public function traceIdGenerate(): void
    {
        $id = TraceId::generate();
        self::assertSame(32, strlen($id->value));
        self::assertTrue(ctype_xdigit($id->value));
    }

    #[Test]
    public function traceIdNormalizesToLowercase(): void
    {
        $hex = strtoupper(bin2hex(random_bytes(16)));
        $id = new TraceId($hex);
        self::assertSame(strtolower($hex), $id->value);
    }

    #[Test]
    public function traceIdRejectsAllZeros(): void
    {
        $this->expectException(InvalidTraceContextException::class);
        new TraceId(str_repeat('0', 32));
    }

    #[Test]
    public function traceIdEquals(): void
    {
        $hex = bin2hex(random_bytes(16));
        $a = new TraceId($hex);
        $b = new TraceId($hex);
        self::assertTrue($a->equals($b));
    }

    #[Test]
    public function traceIdStringRepresentation(): void
    {
        $hex = bin2hex(random_bytes(16));
        $id = new TraceId($hex);
        self::assertSame($hex, (string) $id);
    }

    // ── LogEntry ─────────────────────────────────────────────────────────

    #[Test]
    public function logEntryCreate(): void
    {
        $entry = LogEntry::create(LogLevel::Info, 'hello', ['key' => 'val']);

        self::assertSame(LogLevel::Info, $entry->level);
        self::assertSame('hello', $entry->message);
        self::assertSame(['key' => 'val'], $entry->context);
        self::assertGreaterThan(0.0, $entry->timestamp);
    }

    #[Test]
    public function logEntryWithTraceContext(): void
    {
        $entry = LogEntry::create(LogLevel::Error, 'fail');
        $enriched = $entry->withTraceContext('abc123def456abc123def456abc123de', 'span1234span1234');

        self::assertNull($entry->traceId);
        self::assertSame('abc123def456abc123def456abc123de', $enriched->traceId);
        self::assertSame('span1234span1234', $enriched->spanId);
        self::assertSame($entry->message, $enriched->message);
    }

    // ── MetricPoint ──────────────────────────────────────────────────────

    #[Test]
    public function metricPointCounter(): void
    {
        $point = MetricPoint::counter('requests', 42.0, ['method' => 'GET']);

        self::assertSame('requests', $point->name);
        self::assertSame(MetricType::Counter, $point->type);
        self::assertSame(42.0, $point->value);
        self::assertSame(['method' => 'GET'], $point->labels);
        self::assertGreaterThan(0.0, $point->timestamp);
    }

    #[Test]
    public function metricPointGauge(): void
    {
        $point = MetricPoint::gauge('memory_mb', 256.5);
        self::assertSame(MetricType::Gauge, $point->type);
    }

    #[Test]
    public function metricPointHistogram(): void
    {
        $point = MetricPoint::histogram('latency_ms', 12.5);
        self::assertSame(MetricType::Histogram, $point->type);
    }
}
