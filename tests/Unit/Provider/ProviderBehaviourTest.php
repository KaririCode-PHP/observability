<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Exception\ServiceResolutionException;
use KaririCode\Observability\Integration\ClassDiscoveryScanner;
use KaririCode\Observability\Integration\RateLimitedLogger;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\Tests\Fixtures\Attribute\StubService;
use KaririCode\Observability\Tests\Fixtures\Container\ArrayContainer;
use KaririCode\Observability\Tests\Fixtures\Decorator\Checkout;
use KaririCode\Observability\Tests\Fixtures\Decorator\CheckoutService;
use KaririCode\Observability\Tests\Fixtures\Exporter\SpyExporter;
use KaririCode\Observability\Tracing\SpanImpl;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * What the provider's configuration does, observed through behaviour rather
 * than through its private wiring.
 */
final class ProviderBehaviourTest extends TestCase
{
    public function testEveryFactoryCachesItsInstance(): void
    {
        $provider = new ObservabilityServiceProvider();

        foreach (['resourceFactory', 'propagatorFactory', 'samplerFactory', 'exporterFactory', 'metricCollectorFactory', 'contextStorageFactory'] as $factory) {
            self::assertSame($provider->{$factory}(), $provider->{$factory}(), $factory);
        }
    }

    public function testAContainerEntryOfTheWrongTypeIsAContainerFailure(): void
    {
        $container = new ArrayContainer();
        $container->instance(ContextStorage::class, new \stdClass());
        $provider = new ObservabilityServiceProvider();
        $provider->register($container);

        $this->expectException(ServiceResolutionException::class);
        $this->expectExceptionCode(8242);
        $provider->contextStorageFactory();
    }

    public function testAnApplicationLoggerAloneLeavesTheStorageToTheProvider(): void
    {
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, new NullLogger());
        $provider = new ObservabilityServiceProvider();
        $provider->register($container);

        self::assertInstanceOf(FiberContextStorage::class, $provider->contextStorageFactory());
        self::assertSame($provider->contextStorageFactory(), $container->get(ContextStorage::class));
    }

    public function testSampleRateOneSamplesEverythingAndNegativeRatesClampToZero(): void
    {
        self::assertSame('ParentBased(AlwaysOnSampler)', new ObservabilityServiceProvider(['tracing' => ['sample_rate' => 1.0]])->samplerFactory()->description());
        self::assertSame('ParentBased(TraceIdRatioSampler(0))', new ObservabilityServiceProvider(['tracing' => ['sample_rate' => -0.5]])->samplerFactory()->description());
    }

    public function testDefaultBatchesHoldFiveHundredTwelveSpans(): void
    {
        $spy = new SpyExporter();
        $tracer = new ObservabilityServiceProvider(['tracing' => ['exporter' => $spy, 'retry_policy' => self::noRetry()]])->tracerFactory();

        for ($i = 0; $i < 511; $i++) {
            $tracer->startSpan("s{$i}")->end();
        }
        $before = $spy->exportedCount;
        $tracer->startSpan('s511')->end();

        self::assertSame([0, 512], [$before, $spy->exportedCount]);
    }

    public function testDefaultSpanLimitsKeepOneHundredTwentyEightEntries(): void
    {
        $span = new ObservabilityServiceProvider()->tracerFactory()->startSpan('limited');
        self::assertInstanceOf(SpanImpl::class, $span);
        for ($i = 0; $i < 129; $i++) {
            $span->setAttribute("a{$i}", $i);
            $span->addEvent("e{$i}");
        }

        self::assertSame([128, 128], [count($span->attributes), count($span->events)]);
    }

    public function testTheBuiltInBreakerOpensAfterTheConfiguredFailures(): void
    {
        foreach ([[[], 5], [['cb_threshold' => 2], 2]] as [$settings, $expectedCalls]) {
            $spy = new SpyExporter(succeeds: false);
            $tracer = new ObservabilityServiceProvider(['tracing' => [
                'exporter' => $spy, 'circuit_breaker' => true, 'batch_size' => 1, 'retry_policy' => self::noRetry(),
            ] + $settings])->tracerFactory();

            for ($i = 0; $i < 8; $i++) {
                $tracer->startSpan("s{$i}")->end();
            }

            self::assertSame($expectedCalls, $spy->exportCalls, json_encode($settings) ?: '');
        }
    }

    public function testRateLimitSetsATwoSecondBurst(): void
    {
        $logger = new ObservabilityServiceProvider(['logging' => ['rate_limit' => 1.0, 'level' => 'Emergency']])->loggerFactory();
        self::assertInstanceOf(RateLimitedLogger::class, $logger);

        $logger->info('one');
        $logger->info('two');
        $logger->info('three');

        self::assertSame(1, $logger->droppedCount);
    }

    public function testTheConfigReaderConvertsStringsAndIgnoresWrongTypes(): void
    {
        $values = [
            'observability.environment' => 7,
            'observability.tracing.sample_rate' => '0.25',
            'observability.tracing.batch_size' => 'many',
            'observability.metrics.buckets' => ['0.5', 'x', 2],
        ];
        $provider = ObservabilityServiceProvider::fromConfigReader(static fn(string $key, mixed $default): mixed => $values[$key] ?? $default);

        self::assertSame('production', $provider->resourceFactory()->environment);
        self::assertSame('ParentBased(TraceIdRatioSampler(0.25))', $provider->samplerFactory()->description());
        $metrics = $provider->metricCollectorFactory();
        $metrics->histogram('h', 1.0);
        $histogram = array_values($metrics->collect()->histograms)[0] ?? self::fail('histogram expected');
        self::assertSame(['0.5', '2', '+Inf'], array_map(strval(...), array_keys($histogram->buckets())));
    }

    public function testDecoratorBindingsAreSingletons(): void
    {
        $directory = sys_get_temp_dir() . '/kc-observability-singleton-' . bin2hex(random_bytes(6));
        $container = new ArrayContainer();
        $container->instance(CheckoutService::class, new CheckoutService());
        $provider = new ObservabilityServiceProvider(['instrumentation' => ['decorate' => [Checkout::class => CheckoutService::class], 'cache_dir' => $directory]]);
        $provider->register($container);
        $provider->boot();

        self::assertSame($container->get(Checkout::class), $container->get(Checkout::class));

        array_map(unlink(...), glob($directory . '/*') ?: []);
        @rmdir($directory);
    }

    public function testScanDirectoriesGoThroughTheClassFinder(): void
    {
        $container = new ArrayContainer();
        $container->instance(StubService::class, new StubService());
        $provider = new ObservabilityServiceProvider(['instrumentation' => [
            'scan_dirs' => ['src'],
            'discovery' => static fn(string $attribute, array $directories): array => $directories === ['src'] ? [StubService::class] : [],
        ]]);
        $provider->register($container);
        $provider->boot();

        self::assertTrue($container->has(ClassDiscoveryScanner::proxyId(StubService::class)));
    }

    private static function noRetry(): RetryPolicy
    {
        return new class implements RetryPolicy {
            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                return false;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 0;
            }
        };
    }
}
