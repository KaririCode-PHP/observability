<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Property;

use KaririCode\Observability\Core\Exporter\ExponentialBackoffPolicy;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Core\Tracing\ActiveSpans;
use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Core\Tracing\NoopSpan;
use KaririCode\Observability\Core\Tracing\Propagator\B3Propagator;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Integration\PayloadSigner;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Property-based tests (Spec V4.3.3 §19): each property runs on RUNS inputs
 * drawn from a seeded Mt19937 engine. A failure message names the seed, which
 * replays the exact input; there is no shrinking.
 */
final class PropertyTest extends TestCase
{
    private const int RUNS = 200;

    private const int BASE_SEED = 20261001;

    private const array TEXT = ['a', 'Z', '9', ' ', '"', '\\', "\n", '=', ',', '{', '}', 'é', '漢', '.', '@', '-', "\t", '\'', '%'];

    #[Test]
    public function w3cTraceContextRoundTripsEveryValidContext(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $ids = new IdGenerator($random);
            $context = new SpanContext($ids->traceId(), $ids->spanId(), traceFlags: $random->getInt(0, 1));
            $propagator = new W3CTraceContext();

            $restored = $propagator->extract($propagator->inject($context));

            self::assertSame(
                [$context->traceId, $context->spanId, $context->traceFlags],
                [$restored?->traceId, $restored?->spanId, $restored?->traceFlags],
                "seed {$seed}",
            );
        });
    }

    #[Test]
    public function b3RoundTripsIdsSamplingAndParent(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $ids = new IdGenerator($random);
            $parent = $random->getInt(0, 1) === 1 ? $ids->spanId() : null;
            $context = new SpanContext($ids->traceId(), $ids->spanId(), $parent, traceFlags: $random->getInt(0, 1));
            $propagator = new B3Propagator();

            $restored = $propagator->extract($propagator->inject($context));

            self::assertSame(
                [$context->traceId, $context->spanId, $context->parentSpanId, $context->isSampled()],
                [$restored?->traceId, $restored?->spanId, $restored?->parentSpanId, $restored?->isSampled()],
                "seed {$seed}",
            );
        });
    }

    #[Test]
    public function extractionNeverThrowsOnUntrustedHeaders(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $garbage = self::text($random, 80);
            $mixed = '00-' . bin2hex($random->getBytes(16)) . '-' . self::text($random, 16) . '-0' . $random->getInt(0, 9);

            foreach ([$garbage, $mixed] as $header) {
                $w3c = new W3CTraceContext()->extract(['traceparent' => $header, 'tracestate' => $garbage]);
                $b3 = new B3Propagator()->extract(['b3' => $header]);
                self::assertTrue($w3c === null || preg_match('/^[0-9a-f]{32}$/', $w3c->traceId) === 1, "seed {$seed}");
                self::assertTrue($b3 === null || preg_match('/^[0-9a-f]{32}$/', $b3->traceId) === 1, "seed {$seed}");
            }
        });
    }

    #[Test]
    public function ratioSamplingIsDeterministicAndMonotonicInTheRatio(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $traceId = new IdGenerator($random)->traceId();
            $low = $random->nextFloat();
            $high = $low + (1.0 - $low) * $random->nextFloat();
            $sampled = static fn(float $ratio): bool => new TraceIdRatioSampler($ratio)->shouldSample($traceId, 'op', SpanKind::Internal, null)->isSampled();

            self::assertSame($sampled($low), $sampled($low), "seed {$seed}: same trace, same decision");
            self::assertTrue(!$sampled($low) || $sampled($high), "seed {$seed}: kept at {$low} must be kept at {$high}");
        });
    }

    #[Test]
    public function redactionIsIdempotent(): void
    {
        $tokens = ['user@example.com', '4111 1111 1111 1111', '123.456.789-09', '12.345.678/0001-90', 'Bearer abc.def.ghi', 'password=hunter2', 'hello', 'world', '42'];
        $redaction = new RedactionProcessor();

        $this->forAll(static function (Randomizer $random, int $seed) use ($tokens, $redaction): void {
            $words = array_map(static fn(): string => $tokens[$random->getInt(0, count($tokens) - 1)], range(1, $random->getInt(1, 8)));
            $once = $redaction->process(LogEntry::create(LogLevel::Info, implode(' ', $words)));
            $twice = $redaction->process($once);

            self::assertSame($once->message, $twice->message, "seed {$seed}");
        });
    }

    #[Test]
    public function prometheusLabelValuesSurviveEscaping(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $value = self::text($random, 24);
            $registry = new MetricRegistry();
            $registry->gauge('prop_gauge', 1.0, ['v' => $value]);

            $text = new PrometheusExporter($registry)->render();

            self::assertSame(1, preg_match('/^prop_gauge\{v="((?:[^"\\\\\n]|\\\\.)*)"\} 1$/m', $text, $match), "seed {$seed}: one well-formed sample line");
            self::assertSame($value, strtr($match[1] ?? '', ['\\\\' => '\\', '\\"' => '"', '\\n' => "\n"]), "seed {$seed}");
        });
    }

    #[Test]
    public function backoffDelaysStayWithinTheJitterBand(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $base = $random->getInt(1, 1_000);
            $cap = $random->getInt($base, 100_000);
            $attempt = $random->getInt(1, 40);
            $policy = new ExponentialBackoffPolicy(maxRetries: 50, baseDelayMs: $base, maxDelayMs: $cap, randomizer: $random);

            $nominal = min($cap, $base * (1 << min(30, $attempt - 1)));
            $delay = $policy->delayMilliseconds(new \RuntimeException(), $attempt);

            self::assertGreaterThanOrEqual((int) floor($nominal * 0.75), $delay, "seed {$seed}");
            self::assertLessThanOrEqual((int) ceil($nominal * 1.25), $delay, "seed {$seed}");
        });
    }

    #[Test]
    public function theActiveSpanIsAlwaysTheLastOneStillOpen(): void
    {
        $this->forAll(static function (Randomizer $random, int $seed): void {
            $ids = new IdGenerator($random);
            $open = [];
            $stack = new ActiveSpans();
            for ($i = $random->getInt(1, 12); $i > 0; $i--) {
                $span = new NoopSpan(new SpanContext($ids->traceId(), $ids->spanId()), "s{$i}");
                $open[] = $span;
                $stack = $stack->with($span);
            }

            while ($open !== []) {
                self::assertSame($open[count($open) - 1], $stack->current(), "seed {$seed}");
                $index = $random->getInt(0, count($open) - 1);
                $stack = $stack->without($open[$index]);
                array_splice($open, $index, 1);
            }

            self::assertNull($stack->current(), "seed {$seed}");
        });
    }

    #[Group('fail-closed')]
    #[Test]
    public function signedEnvelopesVerifyAndAnySingleByteChangeIsRejected(): void
    {
        $signer = new PayloadSigner(str_repeat('k', 32));

        $this->forAll(static function (Randomizer $random, int $seed) use ($signer): void {
            $payload = $random->getBytes($random->getInt(1, 64));
            $envelope = $signer->sign($payload);
            $position = $random->getInt(0, strlen($envelope) - 1);
            $tampered = substr_replace($envelope, chr(ord($envelope[$position]) ^ $random->getInt(1, 255)), $position, 1);

            self::assertSame($payload, $signer->verify($envelope), "seed {$seed}");
            self::assertNull($signer->verify($tampered), "seed {$seed}: byte {$position}");
        });
    }

    /** @param \Closure(Randomizer, int): void $property */
    private function forAll(\Closure $property): void
    {
        for ($run = 0; $run < self::RUNS; $run++) {
            $seed = self::BASE_SEED + $run;
            $property(new Randomizer(new Mt19937($seed)), $seed);
        }
    }

    private static function text(Randomizer $random, int $maxLength): string
    {
        $text = '';
        for ($i = $random->getInt(0, $maxLength); $i > 0; $i--) {
            $text .= self::TEXT[$random->getInt(0, count(self::TEXT) - 1)];
        }

        return $text;
    }
}
