<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Exception\UnexpectedServiceTypeException;
use KaririCode\Observability\Integration\ClassDiscoveryScanner;
use KaririCode\Observability\Integration\RateLimitedLogger;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\Tests\Fixture\Attribute\StubService;
use KaririCode\Observability\Tests\Fixture\Container\ArrayContainer;
use KaririCode\Observability\Tests\Fixture\Decorator\Checkout;
use KaririCode\Observability\Tests\Fixture\Decorator\CheckoutService;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * What the provider's configuration does, observed through behaviour rather
 * than through its private wiring.
 */
final class ProviderBehaviourTest extends TestCase
{
    #[Test]
    public function everyFactoryCachesItsInstance(): void
    {
        $provider = new ObservabilityServiceProvider();

        foreach (['resourceFactory', 'propagatorFactory', 'samplerFactory', 'exporterFactory', 'metricCollectorFactory', 'contextStorageFactory'] as $factory) {
            self::assertSame($provider->{$factory}(), $provider->{$factory}(), $factory);
        }
    }

    #[Test]
    public function aContainerEntryOfTheWrongTypeIsAContainerFailure(): void
    {
        $container = new ArrayContainer();
        $container->instance(ContextStorage::class, new \stdClass());
        $provider = new ObservabilityServiceProvider();
        $provider->register($container);

        $this->expectException(UnexpectedServiceTypeException::class);
        $this->expectExceptionCode(8242);
        $provider->contextStorageFactory();
    }

    #[Test]
    public function anApplicationLoggerAloneLeavesTheStorageToTheProvider(): void
    {
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, new NullLogger());
        $provider = new ObservabilityServiceProvider();
        $provider->register($container);

        self::assertInstanceOf(FiberContextStorage::class, $provider->contextStorageFactory());
        self::assertSame($provider->contextStorageFactory(), $container->get(ContextStorage::class));
    }

    #[Test]
    public function sampleRateOneSamplesEverythingAndNegativeRatesClampToZero(): void
    {
        self::assertSame('ParentBased(AlwaysOnSampler)', new ObservabilityServiceProvider(['tracing' => ['sample_rate' => 1.0]])->samplerFactory()->description());
        self::assertSame('ParentBased(TraceIdRatioSampler(0))', new ObservabilityServiceProvider(['tracing' => ['sample_rate' => -0.5]])->samplerFactory()->description());
    }

    #[Test]
    public function defaultBatchesHoldFiveHundredTwelveSpans(): void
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

    #[Test]
    public function defaultSpanLimitsKeepOneHundredTwentyEightEntries(): void
    {
        $span = new ObservabilityServiceProvider()->tracerFactory()->startSpan('limited');
        self::assertInstanceOf(Span::class, $span);
        for ($i = 0; $i < 129; $i++) {
            $span->setAttribute("a{$i}", $i);
            $span->addEvent("e{$i}");
        }

        self::assertSame([128, 128], [count($span->attributes), count($span->events)]);
    }

    #[Test]
    public function theBuiltInBreakerOpensAfterTheConfiguredFailures(): void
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

    #[Test]
    public function rateLimitSetsATwoSecondBurst(): void
    {
        $logger = new ObservabilityServiceProvider(['logging' => ['rate_limit' => 1.0, 'level' => 'Emergency']])->loggerFactory();
        self::assertInstanceOf(RateLimitedLogger::class, $logger);

        $logger->info('one');
        $logger->info('two');
        $logger->info('three');

        self::assertSame(1, $logger->droppedCount);
    }

    #[Test]
    public function theConfigReaderConvertsNumericStrings(): void
    {
        $values = [
            'observability.tracing.sample_rate' => '0.25',
            'observability.metrics.buckets' => ['0.5', 2],
        ];
        $provider = ObservabilityServiceProvider::fromConfigReader(static fn(string $key, mixed $default): mixed => $values[$key] ?? $default);

        self::assertSame('production', $provider->resourceFactory()->environment);
        self::assertSame('ParentBased(TraceIdRatioSampler(0.25))', $provider->samplerFactory()->description());
        $metrics = $provider->metricCollectorFactory();
        $metrics->histogram('h', 1.0);
        $histogram = array_values($metrics->collect()->histograms)[0] ?? self::fail('histogram expected');
        self::assertSame(['0.5', '2', '+Inf'], array_map(strval(...), array_keys($histogram->buckets())));
    }

    #[Test]
    public function withoutBucketsTheHistogramsUseTheDefaultsOfTheRegistry(): void
    {
        $bounds = static function (MetricCollector $metrics): array {
            $metrics->histogram('h', 0.3);
            $histogram = array_values($metrics->collect()->histograms)[0] ?? self::fail('histogram expected');

            return $histogram->buckets();
        };
        $defaults = $bounds(new MetricRegistry());

        self::assertSame(15, count($defaults));
        self::assertSame($defaults, $bounds(new ObservabilityServiceProvider()->metricCollectorFactory()));
        self::assertSame($defaults, $bounds(ObservabilityServiceProvider::fromConfigReader(static fn(string $key, mixed $default): mixed => $default)->metricCollectorFactory()));
        self::assertSame(['50' => 1, '+Inf' => 1], $bounds(new ObservabilityServiceProvider(['metrics' => ['buckets' => [50.0]]])->metricCollectorFactory()));
    }

    #[Test]
    public function decoratorBindingsAreSingletons(): void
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

    #[Test]
    public function scanDirectoriesGoThroughTheClassFinder(): void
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
