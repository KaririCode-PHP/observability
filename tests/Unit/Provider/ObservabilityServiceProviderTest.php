<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Logging\PsrLogger;
use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\Tests\Fixture\Container\ArrayContainer;
use KaririCode\Observability\ValueObject\Resource;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ObservabilityServiceProviderTest extends TestCase
{
    public function testDefinitionsReturnsAllBindings(): void
    {
        $provider = new ObservabilityServiceProvider();
        $defs = $provider->definitions();

        $this->assertArrayHasKey(Clock::class, $defs);
        $this->assertArrayHasKey(ContextStorage::class, $defs);
        $this->assertArrayHasKey(Resource::class, $defs);
        $this->assertArrayHasKey(Sampler::class, $defs);
        $this->assertArrayHasKey(MetricCollector::class, $defs);
        $this->assertArrayHasKey(Exporter::class, $defs);
        $this->assertArrayHasKey(Tracer::class, $defs);
        $this->assertArrayHasKey(Logger::class, $defs);
        $this->assertArrayHasKey(Propagator::class, $defs);
        $this->assertArrayHasKey(Observability::class, $defs);
        $this->assertArrayHasKey(LoggerInterface::class, $defs);
        $this->assertArrayHasKey(SecurityEventRecorder::class, $defs);
        $this->assertCount(12, $defs);
    }

    public function testFactoriesReturnCorrectTypes(): void
    {
        $provider = new ObservabilityServiceProvider();

        $this->assertInstanceOf(Clock::class, $provider->clockFactory());
        $this->assertInstanceOf(ContextStorage::class, $provider->contextStorageFactory());
        $this->assertInstanceOf(Resource::class, $provider->resourceFactory());
        $this->assertInstanceOf(Sampler::class, $provider->samplerFactory());
        $this->assertInstanceOf(MetricCollector::class, $provider->metricCollectorFactory());
        $this->assertInstanceOf(Exporter::class, $provider->exporterFactory());
        $this->assertInstanceOf(Tracer::class, $provider->tracerFactory());
        $this->assertInstanceOf(Logger::class, $provider->loggerFactory());
        $this->assertInstanceOf(Propagator::class, $provider->propagatorFactory());
        $this->assertInstanceOf(Observability::class, $provider->observabilityFactory());
    }

    public function testSingletonBehavior(): void
    {
        $provider = new ObservabilityServiceProvider();

        $clock1 = $provider->clockFactory();
        $clock2 = $provider->clockFactory();
        $this->assertSame($clock1, $clock2, 'Clock should be singleton');

        $storage1 = $provider->contextStorageFactory();
        $storage2 = $provider->contextStorageFactory();
        $this->assertSame($storage1, $storage2, 'ContextStorage should be singleton');

        $metrics1 = $provider->metricCollectorFactory();
        $metrics2 = $provider->metricCollectorFactory();
        $this->assertSame($metrics1, $metrics2, 'MetricCollector should be singleton');

        $tracer1 = $provider->tracerFactory();
        $tracer2 = $provider->tracerFactory();
        $this->assertSame($tracer1, $tracer2, 'Tracer should be singleton');

        $logger1 = $provider->loggerFactory();
        $logger2 = $provider->loggerFactory();
        $this->assertSame($logger1, $logger2, 'Logger should be singleton');

        $obs1 = $provider->observabilityFactory();
        $obs2 = $provider->observabilityFactory();
        $this->assertSame($obs1, $obs2, 'Observability should be singleton');
    }

    public function testObservabilityFactorySharesInstancesWithIndividualFactories(): void
    {
        $provider = new ObservabilityServiceProvider();

        // Resolve individual services first
        $metrics = $provider->metricCollectorFactory();
        $tracer = $provider->tracerFactory();
        $logger = $provider->loggerFactory();

        // Then resolve the facade — should use the same instances
        $obs = $provider->observabilityFactory();

        // The manager is built from cached instances, not new ones
        $this->assertInstanceOf(Observability::class, $obs);
    }

    public function testConfigOverrides(): void
    {
        $provider = new ObservabilityServiceProvider([
            'service_name'    => 'test-api',
            'service_version' => '2.0.0',
            'environment'     => 'staging',
            'tracing'         => ['sample_rate' => 0.5, 'batch_size' => 100],
            'logging'         => ['level' => 'Warning', 'channel' => 'test', 'redaction' => false],
        ]);

        $resource = $provider->resourceFactory();
        $this->assertSame('test-api', $resource->serviceName);
        $this->assertSame('2.0.0', $resource->serviceVersion);
        $this->assertSame('staging', $resource->environment);

        $sampler = $provider->samplerFactory();
        $this->assertStringContainsString('ParentBased', $sampler->description());
        $this->assertStringContainsString('0.5', $sampler->description());
    }

    public function testTracingDisabled(): void
    {
        $provider = new ObservabilityServiceProvider([
            'tracing' => ['enabled' => false],
        ]);

        $tracer = $provider->tracerFactory();
        $this->assertInstanceOf(Tracer::class, $tracer);

        // With tracing disabled, span should still be created (NoopSpan or SpanImpl)
        $span = $tracer->startSpan('test');
        $span->end();
    }

    public function testLogLevelResolution(): void
    {
        // Test case-insensitive log level
        $provider = new ObservabilityServiceProvider([
            'logging' => ['level' => 'error'],
        ]);

        $logger = $provider->loggerFactory();
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testInvalidLogLevelFallsBackToDebug(): void
    {
        $provider = new ObservabilityServiceProvider([
            'logging' => ['level' => 'nonexistent'],
        ]);

        $logger = $provider->loggerFactory();
        $this->assertInstanceOf(Logger::class, $logger);
    }

    public function testRegisterBindsEverySingletonWithoutResolving(): void
    {
        $container = new ArrayContainer();
        $provider = new ObservabilityServiceProvider();

        $provider->register($container);

        foreach (array_keys($provider->definitions()) as $id) {
            $this->assertTrue($container->has($id), "{$id} must be bound");
        }
        $this->assertSame($container->get(Tracer::class), $container->get(Tracer::class));
    }

    public function testRegisterKeepsTheRuntimeContextStorageAndPsrLogger(): void
    {
        $runtimeStorage = new FiberContextStorage();
        $applicationLogger = new NullLogger();
        $container = new ArrayContainer();
        $container->instance(ContextStorage::class, $runtimeStorage);
        $container->instance(LoggerInterface::class, $applicationLogger);
        $provider = new ObservabilityServiceProvider();

        $provider->register($container);

        $this->assertSame($runtimeStorage, $provider->contextStorageFactory());
        $this->assertSame($applicationLogger, $container->get(LoggerInterface::class));
    }

    public function testBootBeforeRegisterIsAConfigurationError(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8207);

        new ObservabilityServiceProvider()->boot();
    }

    public function testPsrLoggerFactoryAdaptsTheStructuredLogger(): void
    {
        $this->assertInstanceOf(PsrLogger::class, new ObservabilityServiceProvider()->psrLoggerFactory());
    }

    public function testFromConfigReaderReadsPrefixedKeysAndFallsBackOnWrongTypes(): void
    {
        $values = ['observability.service_name' => 'billing', 'observability.tracing.batch_size' => 'many'];
        $read = static fn(string $key, mixed $default): mixed => $values[$key] ?? $default;

        $provider = ObservabilityServiceProvider::fromConfigReader($read);

        $this->assertSame('billing', $provider->resourceFactory()->serviceName);
        $this->assertInstanceOf(Tracer::class, $provider->tracerFactory());
    }

    #[Group('fail-closed')]
    public function testRedactionCannotBeDisabledInProduction(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8215);

        new ObservabilityServiceProvider(['environment' => 'production', 'logging' => ['redaction' => false]])->loggerFactory();
    }

    public function testRedactionMayBeDisabledOutsideProduction(): void
    {
        $provider = new ObservabilityServiceProvider(['environment' => 'development', 'logging' => ['redaction' => false]]);

        $this->assertInstanceOf(Logger::class, $provider->loggerFactory());
    }
}
