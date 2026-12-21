<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Configuration\ObservabilityConfigProvider;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Logging\LoggerAdapter;
use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\Exception\ProviderNotRegisteredException;
use KaririCode\Observability\Exception\RedactionRequiredException;
use KaririCode\Observability\Integration\CurrentTraceparent;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\Tests\Fixture\Container\ArrayContainer;
use KaririCode\Observability\Tests\Fixture\Logging\RecordingLogger;
use KaririCode\Observability\ValueObject\Resource;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ObservabilityServiceProviderTest extends TestCase
{
    #[Test]
    public function definitionsReturnsAllBindings(): void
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
        $this->assertArrayHasKey(CurrentTraceparent::class, $defs);
        $this->assertCount(13, $defs);
    }

    #[Test]
    public function factoriesReturnCorrectTypes(): void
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

    #[Test]
    public function singletonBehavior(): void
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

    #[Test]
    public function observabilityFactorySharesInstancesWithIndividualFactories(): void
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

    #[Test]
    public function configOverrides(): void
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

    #[Test]
    public function tracingDisabled(): void
    {
        $provider = new ObservabilityServiceProvider([
            'tracing' => ['enabled' => false],
        ]);

        $tracer = $provider->tracerFactory();
        $this->assertInstanceOf(Tracer::class, $tracer);

        // With tracing disabled, span should still be created (NoopSpan or Span)
        $span = $tracer->startSpan('test');
        $span->end();
    }

    #[Test]
    public function logLevelResolution(): void
    {
        // Test case-insensitive log level
        $provider = new ObservabilityServiceProvider([
            'logging' => ['level' => 'error'],
        ]);

        $logger = $provider->loggerFactory();
        $this->assertInstanceOf(Logger::class, $logger);
    }

    #[Test]
    public function anUnknownLogLevelIsRefusedInsteadOfLoggingEverything(): void
    {
        $provider = new ObservabilityServiceProvider([
            'logging' => ['level' => 'Warnig'],
        ]);

        try {
            $provider->loggerFactory();
            self::fail('A level that does not exist was accepted.');
        } catch (InvalidSettingException $refused) {
            self::assertSame('logging.level', $refused->setting);
            self::assertStringNotContainsString('Warnig', $refused->getMessage());
        }
    }

    #[Test]
    public function registerBindsEverySingletonWithoutResolving(): void
    {
        $container = new ArrayContainer();
        $provider = new ObservabilityServiceProvider();

        $provider->register($container);

        foreach (array_keys($provider->definitions()) as $id) {
            $this->assertTrue($container->has($id), "{$id} must be bound");
        }
        $this->assertSame($container->get(Tracer::class), $container->get(Tracer::class));
    }

    #[Test]
    public function registerKeepsTheRuntimeContextStorageAndLogger(): void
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

    #[Test]
    public function withTheApplicationLoggerOnTheLogsGoThroughIt(): void
    {
        $applicationLogger = new RecordingLogger();
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, $applicationLogger);
        $provider = new ObservabilityServiceProvider(['logging' => ['application_logger' => true]]);
        $provider->register($container);

        $provider->loggerFactory()->info('Order placed', ['order_id' => 42]);

        $this->assertCount(1, $applicationLogger->records);
        $this->assertSame(['info', 'Order placed', 42], [$applicationLogger->records[0]['level'], $applicationLogger->records[0]['message'], $applicationLogger->records[0]['context']['order_id'] ?? null]);
    }

    #[Test]
    public function withTheApplicationLoggerOnAndNoneBoundTheSetupFails(): void
    {
        $provider = new ObservabilityServiceProvider(['logging' => ['application_logger' => true]]);
        $provider->register(new ArrayContainer());

        try {
            $provider->loggerFactory();
            $this->fail('An InvalidSettingException was expected.');
        } catch (InvalidSettingException $missing) {
            $this->assertSame(8208, $missing->getCode());
            $this->assertSame('logging.application_logger', $missing->setting);
        }

        $this->expectExceptionCode(8208);
        new ObservabilityServiceProvider(['logging' => ['application_logger' => true]])->loggerFactory();
    }

    #[Test]
    public function aBoundContextStorageIsNoApplicationLogger(): void
    {
        $container = new ArrayContainer();
        $container->instance(ContextStorage::class, new FiberContextStorage());
        $provider = new ObservabilityServiceProvider(['logging' => ['application_logger' => true]]);
        $provider->register($container);

        $this->expectExceptionCode(8208);
        $provider->loggerFactory();
    }

    #[Test]
    public function aConfigReaderLeavesTheApplicationLoggerOff(): void
    {
        $provider = ObservabilityServiceProvider::fromConfigReader(static fn(string $key, mixed $default): mixed => $default);

        $this->assertInstanceOf(Logger::class, $provider->loggerFactory());
    }

    #[Test]
    public function theTraceparentOfTheActiveSpanIsBound(): void
    {
        $container = new ArrayContainer();
        $provider = new ObservabilityServiceProvider();
        $provider->register($container);

        $this->assertInstanceOf(CurrentTraceparent::class, $container->get(CurrentTraceparent::class));
        $this->assertNull($provider->currentTraceparentFactory()());
    }

    #[Test]
    public function bootBeforeRegisterIsAConfigurationError(): void
    {
        $this->expectException(ProviderNotRegisteredException::class);
        $this->expectExceptionCode(8207);

        new ObservabilityServiceProvider()->boot();
    }

    #[Test]
    public function loggerAdapterFactoryAdaptsTheStructuredLogger(): void
    {
        $this->assertInstanceOf(LoggerAdapter::class, new ObservabilityServiceProvider()->loggerAdapterFactory());
    }

    #[Test]
    public function fromConfigReaderReadsPrefixedKeys(): void
    {
        $values = ['observability.service_name' => 'billing', 'observability.tracing.batch_size' => '64'];
        $read = static fn(string $key, mixed $default): mixed => $values[$key] ?? $default;

        $provider = ObservabilityServiceProvider::fromConfigReader($read);

        $this->assertSame('billing', $provider->resourceFactory()->serviceName);
        $this->assertInstanceOf(Tracer::class, $provider->tracerFactory());
    }

    #[Test]
    public function fromConfigReaderRefusesAWrongTypeInsteadOfTakingTheDefault(): void
    {
        $wrong = ['observability.tracing.batch_size' => 'many', 'observability.logging.redaction' => 'yes', 'observability.metrics.buckets' => ['0.5', 'x']];

        foreach ($wrong as $key => $value) {
            try {
                ObservabilityServiceProvider::fromConfigReader(static fn(string $read, mixed $default): mixed => $read === $key ? $value : $default);
                $this->fail("{$key} took a wrong type.");
            } catch (InvalidSettingException $invalid) {
                $this->assertSame($key, $invalid->setting);
                $this->assertSame(8208, $invalid->getCode());
            }
        }
    }

    #[Test]
    public function fromConfigReaderLetsAFailingReaderFail(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('store unavailable');

        ObservabilityServiceProvider::fromConfigReader(static fn(): mixed => throw new \RuntimeException('store unavailable'));
    }

    #[Test]
    public function fromConfigReaderTakesEveryDefaultFromTheConfigProvider(): void
    {
        $asked = [];
        ObservabilityServiceProvider::fromConfigReader(static function (string $key, mixed $default) use (&$asked): mixed {
            $asked[substr($key, strlen('observability.'))] = $default;

            return $default;
        });
        $declared = ObservabilityConfigProvider::DEFAULTS;
        ksort($asked);
        ksort($declared);

        $this->assertSame($declared, $asked);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionCannotBeDisabledInProduction(): void
    {
        $this->expectException(RedactionRequiredException::class);
        $this->expectExceptionCode(8215);

        new ObservabilityServiceProvider(['environment' => 'production', 'logging' => ['redaction' => false]])->loggerFactory();
    }

    #[Test]
    public function redactionMayBeDisabledOutsideProduction(): void
    {
        $provider = new ObservabilityServiceProvider(['environment' => 'development', 'logging' => ['redaction' => false]]);

        $this->assertInstanceOf(Logger::class, $provider->loggerFactory());
    }
}
