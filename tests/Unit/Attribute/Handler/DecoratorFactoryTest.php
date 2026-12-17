<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Attribute\Handler;

use KaririCode\Observability\Attribute\Handler\DecoratorFactory;
use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Tests\Fixture\Attribute\StubService;
use KaririCode\Observability\Tests\Fixture\Decorator\Builder;
use KaririCode\Observability\Tests\Fixture\Decorator\Checkout;
use KaririCode\Observability\Tests\Fixture\Decorator\CheckoutService;
use KaririCode\Observability\Tests\Fixture\Decorator\InstrumentedMutator;
use KaririCode\Observability\Tests\Fixture\Decorator\Mutator;
use KaririCode\Observability\Tests\Fixture\Decorator\StaticBuilder;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DecoratorFactoryTest extends TestCase
{
    private string $cacheDirectory;
    private SpyExporter $exporter;
    private TracerImpl $tracer;
    private MetricRegistry $metrics;
    private DecoratorFactory $factory;

    protected function setUp(): void
    {
        $this->cacheDirectory = sys_get_temp_dir() . '/kc-observability-test-' . bin2hex(random_bytes(6));
        $this->exporter = new SpyExporter();
        $this->tracer = new TracerImpl(exporter: $this->exporter);
        $this->metrics = new MetricRegistry();
        $this->factory = new DecoratorFactory(new ServiceInstrumentor($this->tracer, $this->metrics), $this->cacheDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->cacheDirectory)) {
            rmdir($this->cacheDirectory);
        }
    }

    #[Test]
    public function decoratorIsASubtypeOfTheInterfaceOnly(): void
    {
        $decorated = $this->factory->decorate(new CheckoutService(), Checkout::class);

        self::assertInstanceOf(Checkout::class, $decorated);
        self::assertNotInstanceOf(CheckoutService::class, $decorated);
    }

    #[Test]
    public function instrumentedMethodRecordsSpanAndMetrics(): void
    {
        $this->factory->decorate(new CheckoutService(), Checkout::class)->pay('A-1', 10.0);

        self::assertSame(['checkout.pay'], array_map(static fn(SpanImpl $span): string => $span->name, $this->spans()));
        self::assertContains('checkout_payments_total', $this->counterNames());
    }

    #[Test]
    public function implementationDefaultsKeepApplying(): void
    {
        self::assertSame('A-1:10:Usd', $this->factory->decorate(new CheckoutService(), Checkout::class)->pay('A-1', 10.0));
    }

    #[Test]
    public function argumentsOfEveryShapeAreForwarded(): void
    {
        $decorated = $this->factory->decorate(new CheckoutService(), Checkout::class);

        self::assertSame(6, $decorated->total(1, 2, 3));
        self::assertNull($decorated->note());
        self::assertSame('x', $decorated->identify('x'));
        self::assertSame(7, $decorated->identify(7));
        self::assertSame(['priority' => 1], $decorated->tags());
    }

    #[Test]
    public function byReferenceParameterOfAPlainMethodKeepsTheReference(): void
    {
        $value = 'MIXED';
        $this->factory->decorate(new CheckoutService(), Checkout::class)->normalize($value);

        self::assertSame('mixed', $value);
    }

    #[Test]
    public function neverReturningMethodRethrowsAndMarksTheSpan(): void
    {
        $decorated = $this->factory->decorate(new CheckoutService(), Checkout::class);

        try {
            $decorated->refund('A-1');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('A-1', $exception->getMessage());
        }

        self::assertSame(SpanStatus::Error, $this->spans()[0]->status);
    }

    #[Test]
    public function voidStaticAndSelfMethodsDelegate(): void
    {
        $service = new CheckoutService();
        $decorated = $this->factory->decorate($service, Checkout::class);

        $decorated->reset();

        self::assertSame('1.0', $decorated::version());
        self::assertSame($service, $decorated->fluent());
    }

    #[Test]
    public function sameSignatureYieldsTheSameClass(): void
    {
        $first = $this->factory->decorate(new CheckoutService(), Checkout::class);
        $second = $this->factory->decorate(new CheckoutService(), Checkout::class);

        self::assertSame($first::class, $second::class);
    }

    #[Test]
    public function cachedFileIsReusedNotRewritten(): void
    {
        $first = $this->factory->warmUp([Checkout::class => CheckoutService::class]);
        $second = $this->factory->warmUp([Checkout::class => CheckoutService::class]);

        self::assertSame($first, $second);
        self::assertCount(1, glob($this->cacheDirectory . '/*.php') ?: []);
    }

    #[Test]
    public function warmUpWritesFilesAheadOfTime(): void
    {
        $files = $this->factory->warmUp([Checkout::class => CheckoutService::class]);

        self::assertCount(1, $files);
        self::assertFileExists($files[0]);
        self::assertStringContainsString('implements \\' . Checkout::class, (string) file_get_contents($files[0]));
    }

    #[Test]
    public function serviceWithoutAnnotationsIsReturnedUnchanged(): void
    {
        $plain = new \ArrayObject([1, 2]);

        self::assertSame($plain, $this->factory->decorate($plain, \Countable::class));
    }

    #[Test]
    public function serviceMustImplementTheInterface(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8205);

        $this->factory->decorate(new StubService(), Checkout::class);
    }

    #[Test]
    public function staticReturnTypeIsRejected(): void
    {
        $this->expectExceptionCode(8205);

        $this->factory->decorate(new StaticBuilder(), Builder::class);
    }

    #[Test]
    public function instrumentedByReferenceParameterIsRejected(): void
    {
        $this->expectExceptionCode(8205);

        $this->factory->decorate(new InstrumentedMutator(), Mutator::class);
    }

    #[Test]
    public function unwritableCacheDirectoryIsReported(): void
    {
        $blocker = $this->cacheDirectory . '-file';
        touch($blocker);

        try {
            $this->expectExceptionCode(8206);
            new DecoratorFactory(new ServiceInstrumentor(), $blocker . '/nested')->warmUp([Checkout::class => CheckoutService::class]);
        } finally {
            unlink($blocker);
        }
    }

    /** @return list<SpanImpl> */
    private function spans(): array
    {
        $this->tracer->flush();
        $spans = [];
        foreach ($this->exporter->batches as $batch) {
            foreach ($batch as $item) {
                if ($item instanceof SpanImpl) {
                    $spans[] = $item;
                }
            }
        }

        return $spans;
    }

    /** @return list<string> */
    private function counterNames(): array
    {
        return array_values(array_map(
            static fn(Counter $counter): string => $counter->name,
            $this->metrics->collect()->counters,
        ));
    }
}
