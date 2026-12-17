<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Tracing\ActiveSpans;
use KaririCode\Observability\Core\Tracing\ContextCarrier;
use KaririCode\Observability\Core\Tracing\CurrentContext;
use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Trace context kept in the contract ContextStorage: active spans per
 * execution context, carrier capture/restore, seeded IDs.
 */
final class ContextPropagationTest extends TestCase
{
    private const string REMOTE_TRACE = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string REMOTE_SPAN = '00f067aa0ba902b7';

    #[Test]
    public function concurrentFibersSharingOneTracerKeepTheirOwnParents(): void
    {
        $storage = new FiberContextStorage();
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $storage);
        $observed = [];

        $request = static function (string $name) use ($tracer, &$observed): void {
            $root = $tracer->startSpan("{$name}.root", SpanKind::Server);
            \Fiber::suspend(); // The other request runs here
            $child = $tracer->startSpan("{$name}.child");
            $observed[$name] = [$root->spanId, $child->parentSpanId, $tracer->activeSpan()?->name];
            $child->end();
            $root->end();
        };
        $first = new \Fiber($request);
        $second = new \Fiber($request);
        $first->start('first');
        $second->start('second');
        $first->resume();
        $second->resume();

        self::assertSame($observed['first'][0], $observed['first'][1], 'first.child must descend from first.root');
        self::assertSame($observed['second'][0], $observed['second'][1], 'second.child must descend from second.root');
        self::assertSame(['first.child', 'second.child'], [$observed['first'][2], $observed['second'][2]]);
        self::assertNull($tracer->activeSpan(), 'Nothing leaks into the main context');
    }

    #[Test]
    public function anExplicitSpanContextParentContinuesARemoteTrace(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()));

        $span = $tracer->startSpan('consume', SpanKind::Consumer, new SpanContext(self::REMOTE_TRACE, self::REMOTE_SPAN));

        self::assertSame(self::REMOTE_TRACE, $span->traceId);
        self::assertSame(self::REMOTE_SPAN, $span->parentSpanId);
    }

    #[Test]
    public function carrierCapturesTheActiveSpanAndRestoresItAsTheNextParent(): void
    {
        $producer = new FiberContextStorage();
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $producer);
        $dispatch = $tracer->startSpan('orders.dispatch', SpanKind::Producer);
        $headers = new ContextCarrier($producer)->capture();
        $dispatch->end();

        $worker = new FiberContextStorage();
        new ContextCarrier($worker)->restore($headers);
        $job = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $worker)->startSpan('orders.handle', SpanKind::Consumer);

        self::assertSame($dispatch->traceId, $job->traceId);
        self::assertSame($dispatch->spanId, $job->parentSpanId);
    }

    #[Test]
    public function carrierCapturesNothingWithoutAContextAndIgnoresGarbage(): void
    {
        $storage = new FiberContextStorage();
        $carrier = new ContextCarrier($storage);

        $carrier->restore(['traceparent' => "00-zz-\n-01"]);

        self::assertSame([], $carrier->capture());
        self::assertNull(CurrentContext::of($storage));
    }

    #[Test]
    public function currentContextPrefersTheActiveSpanOverARemoteParent(): void
    {
        $storage = new FiberContextStorage();
        $storage->store(SpanContext::class, new SpanContext(self::REMOTE_TRACE, self::REMOTE_SPAN));
        $span = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()), contextStorage: $storage)->startSpan('local');

        self::assertSame($span->spanId, CurrentContext::of($storage)?->spanId);
        $span->end();
        self::assertSame(self::REMOTE_SPAN, CurrentContext::of($storage)?->spanId);
    }

    #[Test]
    public function activeSpansRemovesSpansThatEndOutOfOrder(): void
    {
        $tracer = new TracerImpl(options: new TracerOptions(sampler: new AlwaysOnSampler()));
        $outer = $tracer->startSpan('outer');
        $inner = $tracer->startSpan('inner');

        $outer->end();

        self::assertSame($inner, $tracer->activeSpan());
        self::assertSame([$inner], new ActiveSpans([$outer, $inner])->without($outer)->spans);
    }

    #[Test]
    public function seededGeneratorsRepeatAndNeverProduceInvalidIds(): void
    {
        $first = new IdGenerator(new Randomizer(new Mt19937(42)));
        $second = new IdGenerator(new Randomizer(new Mt19937(42)));

        self::assertSame($first->traceId(), $second->traceId());
        self::assertMatchesRegularExpression('/^(?!0{16}$)[0-9a-f]{16}$/', $first->spanId());
        self::assertMatchesRegularExpression('/^(?!0{32}$)[0-9a-f]{32}$/', new IdGenerator()->traceId());
    }
}
