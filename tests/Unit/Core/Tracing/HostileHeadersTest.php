<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Tracing;

use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Tracing\ContextCarrier;
use KaririCode\Observability\Core\Tracing\CurrentContext;
use KaririCode\Observability\Core\Tracing\Propagator\B3Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Exception\InvalidSpanIdException;
use KaririCode\Observability\Exception\InvalidTraceIdException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Trace headers come from the client: nothing in them may throw, and no
// text that is not an identifier may travel on to a log or another call.

#[CoversClass(B3Propagator::class)]
#[CoversClass(SpanContext::class)]
#[CoversClass(W3CTraceContext::class)]
final class HostileHeadersTest extends TestCase
{
    private const string TRACE = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string SPAN = '00f067aa0ba902b7';

    /** @return iterable<string, array{string}> */
    public static function traceparents(): iterable
    {
        yield 'empty' => [''];
        yield 'three fields' => ['00-' . self::TRACE . '-' . self::SPAN];
        yield 'version ff' => ['ff-' . self::TRACE . '-' . self::SPAN . '-01'];
        yield 'version of one digit' => ['0-' . self::TRACE . '-' . self::SPAN . '-01'];
        yield 'version with a line break' => ["00\n-" . self::TRACE . '-' . self::SPAN . '-01'];
        yield 'a fifth field in version 00' => ['00-' . self::TRACE . '-' . self::SPAN . '-01-extra'];
        yield 'uppercase trace id' => ['00-' . strtoupper(self::TRACE) . '-' . self::SPAN . '-01'];
        yield 'trace id of zeros' => ['00-' . str_repeat('0', 32) . '-' . self::SPAN . '-01'];
        yield 'span id of zeros' => ['00-' . self::TRACE . '-' . str_repeat('0', 16) . '-01'];
        yield 'trace id with a line break' => ['00-' . self::TRACE . "\n-" . self::SPAN . '-01'];
        yield 'span id with a line break' => ['00-' . self::TRACE . '-' . self::SPAN . "\n-01"];
        yield 'flags with a line break' => ['01-' . self::TRACE . '-' . self::SPAN . "-01\n-x"];
        yield 'trace id with a quote' => ['00-' . substr(self::TRACE, 0, 31) . "'-" . self::SPAN . '-01'];
        yield 'flags that are not hexadecimal' => ['00-' . self::TRACE . '-' . self::SPAN . '-zz'];
        yield 'very long' => [str_repeat('00-', 100_000)];
    }

    #[Test]
    #[DataProvider('traceparents')]
    #[Group('fail-closed')]
    public function aMalformedTraceparentStartsNoContext(string $header): void
    {
        self::assertNull(new W3CTraceContext()->extract(['traceparent' => $header]));

        $storage = new FiberContextStorage();
        new ContextCarrier($storage)->restore(['traceparent' => $header, 'tracestate' => 'vendor=1']);

        self::assertNull(CurrentContext::of($storage));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function b3Headers(): iterable
    {
        yield 'empty' => [['b3' => '']];
        yield 'only the sampling state' => [['b3' => '0']];
        yield 'trace id with a line break' => [['b3' => self::TRACE . "\n-" . self::SPAN . '-1']];
        yield 'span id with a line break' => [['b3' => self::TRACE . '-' . self::SPAN . "\n-1"]];
        yield 'span id of zeros' => [['b3' => self::TRACE . '-' . str_repeat('0', 16) . '-1']];
        yield 'short trace id of zeros' => [['b3' => str_repeat('0', 16) . '-' . self::SPAN . '-1']];
        yield 'trace id that is not hexadecimal' => [['b3' => str_repeat('g', 32) . '-' . self::SPAN . '-1']];
        yield 'several headers, no span id' => [['X-B3-TraceId' => self::TRACE]];
        yield 'several headers, a hostile span id' => [['X-B3-TraceId' => self::TRACE, 'X-B3-SpanId' => "x\r\nSet-Cookie: a=b"]];
        yield 'several headers, a hostile trace id' => [['X-B3-TraceId' => '<script>', 'X-B3-SpanId' => self::SPAN]];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('b3Headers')]
    #[Group('fail-closed')]
    public function malformedB3HeadersStartNoContext(array $headers): void
    {
        self::assertNull(new B3Propagator()->extract($headers));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aB3ParentThatIsNoSpanIdIsLeftOut(): void
    {
        $b3 = new B3Propagator();
        $hostile = "x\r\nSet-Cookie: a=b";

        $single = $b3->extract(['b3' => self::TRACE . '-' . self::SPAN . '-1-' . $hostile]);
        $several = $b3->extract(['X-B3-TraceId' => self::TRACE, 'X-B3-SpanId' => self::SPAN, 'X-B3-ParentSpanId' => self::SPAN . "\n"]);

        foreach ([$single, $several] as $context) {
            self::assertNotNull($context);
            self::assertNull($context->parentSpanId);
            self::assertSame(['b3' => self::TRACE . '-' . self::SPAN . '-1'], $b3->inject($context));
        }
        self::assertSame('a2fb4a1d1a96d312', $b3->extract(['b3' => self::TRACE . '-' . self::SPAN . '-1-a2fb4a1d1a96d312'])?->parentSpanId);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTracestateThatIsNoHeaderTextIsLeftOut(): void
    {
        $w3c = new W3CTraceContext();
        $traceparent = '00-' . self::TRACE . '-' . self::SPAN . '-01';

        foreach (["a=1\r\nSet-Cookie: a=b", "a=1\n", "a=\0", "a=\xFF"] as $hostile) {
            $context = $w3c->extract(['traceparent' => $traceparent, 'tracestate' => $hostile]);

            self::assertNotNull($context);
            self::assertSame(['traceparent' => $traceparent], $w3c->inject($context));
        }
        self::assertSame('a=1, b@c=x y', $w3c->extract(['traceparent' => $traceparent, 'tracestate' => 'a=1, b@c=x y'])?->traceState);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIdentifierWithALineBreakIsRefused(): void
    {
        $refused = [];
        foreach ([[self::TRACE . "\n", self::SPAN], [self::TRACE, self::SPAN . "\n"]] as [$traceId, $spanId]) {
            try {
                new SpanContext($traceId, $spanId);
            } catch (InvalidTraceIdException|InvalidSpanIdException $exception) {
                $refused[] = $exception::class;
            }
        }

        self::assertSame([InvalidTraceIdException::class, InvalidSpanIdException::class], $refused);
    }
}
