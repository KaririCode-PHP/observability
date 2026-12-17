<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Provider;

use KaririCode\Observability\Core\Exporter\BatchExporter;
use KaririCode\Observability\Core\Tracing\NoopSpan;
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

/** Spans created through the provider must reach the configured exporter. */
final class ProviderExportWiringTest extends TestCase
{
    #[Test]
    public function configuredExporterReceivesSpansOnFlush(): void
    {
        $spy = new SpyExporter();
        $observability = new ObservabilityServiceProvider([
            'tracing' => ['exporter' => $spy, 'batch_size' => 100],
        ])->observabilityFactory();

        $observability->startSpan('checkout')->end();
        self::assertSame(0, $spy->exportedCount);

        $observability->flush();
        self::assertSame(1, $spy->exportedCount);
    }

    #[Test]
    public function circuitBreakerKeepsTheChainWorking(): void
    {
        $spy = new SpyExporter();
        $observability = new ObservabilityServiceProvider([
            'tracing' => ['exporter' => $spy, 'circuit_breaker' => true],
        ])->observabilityFactory();

        $observability->startSpan('checkout')->end();
        $observability->flush();

        self::assertSame(1, $spy->exportedCount);
    }

    #[Test]
    public function exporterFactoryReturnsOneSharedBatchingChain(): void
    {
        $provider = new ObservabilityServiceProvider();

        self::assertInstanceOf(BatchExporter::class, $provider->exporterFactory());
        self::assertSame($provider->exporterFactory(), $provider->exporterFactory());
    }

    #[Test]
    public function disabledTracingCreatesNoopSpansAndExportsNothing(): void
    {
        $spy = new SpyExporter();
        $observability = new ObservabilityServiceProvider([
            'tracing' => ['enabled' => false, 'exporter' => $spy],
        ])->observabilityFactory();

        $span = $observability->startSpan('ignored');
        self::assertInstanceOf(NoopSpan::class, $span);
        $span->end();
        $observability->flush();

        self::assertSame(0, $spy->exportedCount);
    }

    #[Test]
    public function rateLimitConfigWrapsTheLogger(): void
    {
        $provider = new ObservabilityServiceProvider(['logging' => ['rate_limit' => 10.0]]);

        self::assertInstanceOf(RateLimitedLogger::class, $provider->loggerFactory());
    }

    #[Test]
    public function bootRegistersInstrumentedProxyAliases(): void
    {
        $container = new ArrayContainer();
        $container->instance(StubService::class, new StubService());

        $provider = new ObservabilityServiceProvider([
            'instrumentation' => ['classes' => [StubService::class]],
        ]);
        $provider->register($container);
        $provider->boot();

        self::assertTrue($container->has(ClassDiscoveryScanner::proxyId(StubService::class)));
    }

    #[Test]
    public function bootBindsInterfacesToGeneratedDecorators(): void
    {
        $directory = sys_get_temp_dir() . '/kc-observability-provider-' . bin2hex(random_bytes(6));
        $container = new ArrayContainer();
        $container->instance(CheckoutService::class, new CheckoutService());

        $provider = new ObservabilityServiceProvider([
            'instrumentation' => ['decorate' => [Checkout::class => CheckoutService::class], 'cache_dir' => $directory],
        ]);
        $provider->register($container);
        $provider->boot();

        $resolved = $container->get(Checkout::class);
        self::assertInstanceOf(Checkout::class, $resolved);
        self::assertNotInstanceOf(CheckoutService::class, $resolved);

        array_map(unlink(...), glob($directory . '/*') ?: []);
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
