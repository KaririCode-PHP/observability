<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\ValueObject\Resource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// ── Unit: OtlpTransportTest ──────────────────────────────────────────
// The transport port of OtlpJsonExporter (ADR-023): the payload, the
// headers and the answer pass through the closure the application gives.
// ─────────────────────────────────────────────────────────────────────

#[CoversClass(OtlpJsonExporter::class)]
final class OtlpTransportTest extends TestCase
{
    /** @var list<array{string, string, array<string, string>, int}> */
    private array $sent = [];

    #[Test]
    public function theTransportCarriesTheEncodedSpansAndTheHeaders(): void
    {
        $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), 'checkout', SpanKind::Server);
        $span->end();

        $exported = $this->exporter(answer: true)->export([$span, 'not a span']);

        self::assertTrue($exported);
        self::assertCount(1, $this->sent);
        [$endpoint, $payload, $headers, $timeoutMs] = $this->sent[0];
        self::assertSame('https://otel.internal:4318/v1/traces', $endpoint);
        self::assertSame(['Content-Type' => 'application/json', 'x-api-key' => 'k1'], $headers);
        self::assertSame(2_500, $timeoutMs);

        /** @var array{resourceSpans: list<array{scopeSpans: list<array{spans: list<array{traceId: string, spanId: string, name: string, kind: int, startTimeUnixNano: string}>}>}>} $document */
        $document = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $encoded = $document['resourceSpans'][0]['scopeSpans'][0]['spans'];
        self::assertCount(1, $encoded);
        self::assertSame(['4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', 'checkout', 2], [$encoded[0]['traceId'], $encoded[0]['spanId'], $encoded[0]['name'], $encoded[0]['kind']]);
        self::assertSame($payload, $this->exporter(answer: true)->encode([$span]));
    }

    #[Test]
    public function thePayloadFollowsTheOtlpJsonMapping(): void
    {
        $kinds = [SpanKind::Internal, SpanKind::Server, SpanKind::Client, SpanKind::Producer, SpanKind::Consumer];
        $spans = [];

        foreach ($kinds as $index => $kind) {
            $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', sprintf('00f067aa0ba902b%d', $index), $index === 0 ? null : '00f067aa0ba902b0'), "op{$index}", $kind);
            $span->setAttribute('http.status_code', 200)->setAttribute('ratio', 0.5)->setAttribute('cached', true)->setAttribute('route', '/orders');
            $span->addEvent('retry', ['attempt' => 2]);
            match ($index) {
                1 => $span->setStatus(SpanStatus::Ok),
                2 => $span->setStatus(SpanStatus::Error, 'upstream timed out'),
                default => null,
            };
            $span->end();
            $spans[] = $span;
        }

        /** @var array{resourceSpans: list<array{resource: array{attributes: list<array{key: string}>}, scopeSpans: list<array{scope: array{name: string}, spans: array<array-key, array<string, mixed>>}>}>} $document */
        $document = json_decode(new OtlpJsonExporter('https://otel.internal/v1/traces', new Resource('checkout'))->encode(['skipped', ...$spans]), true, flags: JSON_THROW_ON_ERROR);
        $resource = $document['resourceSpans'][0]['resource']['attributes'];
        $scope = $document['resourceSpans'][0]['scopeSpans'][0];
        $encoded = $scope['spans'];

        self::assertContains('service.name', array_column($resource, 'key'));
        self::assertSame('kariricode-observability', $scope['scope']['name']);
        self::assertTrue(array_is_list($encoded));
        self::assertSame([1, 2, 3, 4, 5], array_column($encoded, 'kind'));
        self::assertSame(['', '00f067aa0ba902b0', '00f067aa0ba902b0', '00f067aa0ba902b0', '00f067aa0ba902b0'], array_column($encoded, 'parentSpanId'));
        self::assertSame([['code' => 0], ['code' => 1], ['code' => 2, 'message' => 'upstream timed out'], ['code' => 0], ['code' => 0]], array_column($encoded, 'status'));
        self::assertIsString($encoded[0]['startTimeUnixNano']);
        self::assertIsString($encoded[0]['endTimeUnixNano']);
        self::assertSame([
            ['key' => 'http.status_code', 'value' => ['intValue' => '200']],
            ['key' => 'ratio', 'value' => ['doubleValue' => 0.5]],
            ['key' => 'cached', 'value' => ['boolValue' => true]],
            ['key' => 'route', 'value' => ['stringValue' => '/orders']],
        ], $encoded[0]['attributes']);

        /** @var list<array{name: string, timeUnixNano: mixed, attributes: list<array{key: string, value: array<string, mixed>}>}> $events */
        $events = $encoded[0]['events'];
        self::assertSame('retry', $events[0]['name']);
        self::assertIsString($events[0]['timeUnixNano']);
        self::assertSame([['key' => 'attempt', 'value' => ['intValue' => '2']]], $events[0]['attributes']);
    }

    #[Test]
    public function theAnswerOfTheTransportIsTheAnswerOfTheExport(): void
    {
        $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), 'checkout', SpanKind::Internal);
        $span->end();

        self::assertFalse($this->exporter(answer: false)->export([$span]));
    }

    #[Test]
    public function withTransportLeavesTheOriginalExporterAsItWas(): void
    {
        $original = new OtlpJsonExporter('https://otel.internal:4318/v1/traces');

        self::assertNotSame($original, $original->withTransport(static fn(): bool => true));
        self::assertNull(new \ReflectionProperty(OtlpJsonExporter::class, 'transport')->getValue($original));
    }

    #[Test]
    public function aBatchWithoutSpansSendsNothing(): void
    {
        self::assertTrue($this->exporter(answer: false)->export(['metric', 42]));
        self::assertSame([], $this->sent);
    }

    private function exporter(bool $answer): OtlpJsonExporter
    {
        return new OtlpJsonExporter(endpoint: 'https://otel.internal:4318/v1/traces', timeoutMs: 2_500, headers: ['x-api-key' => 'k1'])
            ->withTransport(function (string $endpoint, string $payload, array $headers, int $timeoutMs) use ($answer): bool {
                /** @var array<string, string> $headers */
                $this->sent[] = [$endpoint, $payload, $headers, $timeoutMs];

                return $answer;
            });
    }
}
