<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\ValueObject;

use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\MetricType;
use KaririCode\Observability\Exception\InvalidTraceContextException;
use KaririCode\Observability\ValueObject\LogEntry;
use KaririCode\Observability\ValueObject\MetricPoint;
use KaririCode\Observability\ValueObject\TraceId;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    // ── TraceId ──────────────────────────────────────────────────────────

    public function testTraceIdGenerate(): void
    {
        $id = TraceId::generate();
        self::assertSame(32, strlen($id->value));
        self::assertTrue(ctype_xdigit($id->value));
    }

    public function testTraceIdNormalizesToLowercase(): void
    {
        $hex = strtoupper(bin2hex(random_bytes(16)));
        $id = new TraceId($hex);
        self::assertSame(strtolower($hex), $id->value);
    }

    public function testTraceIdRejectsAllZeros(): void
    {
        $this->expectException(InvalidTraceContextException::class);
        new TraceId(str_repeat('0', 32));
    }

    public function testTraceIdEquals(): void
    {
        $hex = bin2hex(random_bytes(16));
        $a = new TraceId($hex);
        $b = new TraceId($hex);
        self::assertTrue($a->equals($b));
    }

    public function testTraceIdStringRepresentation(): void
    {
        $hex = bin2hex(random_bytes(16));
        $id = new TraceId($hex);
        self::assertSame($hex, (string) $id);
    }

    // ── LogEntry ─────────────────────────────────────────────────────────

    public function testLogEntryCreate(): void
    {
        $entry = LogEntry::create(LogLevel::Info, 'hello', ['key' => 'val']);

        self::assertSame(LogLevel::Info, $entry->level);
        self::assertSame('hello', $entry->message);
        self::assertSame(['key' => 'val'], $entry->context);
        self::assertGreaterThan(0.0, $entry->timestamp);
    }

    public function testLogEntryWithTraceContext(): void
    {
        $entry = LogEntry::create(LogLevel::Error, 'fail');
        $enriched = $entry->withTraceContext('abc123def456abc123def456abc123de', 'span1234span1234');

        self::assertNull($entry->traceId);
        self::assertSame('abc123def456abc123def456abc123de', $enriched->traceId);
        self::assertSame('span1234span1234', $enriched->spanId);
        self::assertSame($entry->message, $enriched->message);
    }

    // ── MetricPoint ──────────────────────────────────────────────────────

    public function testMetricPointCounter(): void
    {
        $point = MetricPoint::counter('requests', 42.0, ['method' => 'GET']);

        self::assertSame('requests', $point->name);
        self::assertSame(MetricType::Counter, $point->type);
        self::assertSame(42.0, $point->value);
        self::assertSame(['method' => 'GET'], $point->labels);
        self::assertGreaterThan(0.0, $point->timestamp);
    }

    public function testMetricPointGauge(): void
    {
        $point = MetricPoint::gauge('memory_mb', 256.5);
        self::assertSame(MetricType::Gauge, $point->type);
    }

    public function testMetricPointHistogram(): void
    {
        $point = MetricPoint::histogram('latency_ms', 12.5);
        self::assertSame(MetricType::Histogram, $point->type);
    }
}
