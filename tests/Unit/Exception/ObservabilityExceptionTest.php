<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Exception\ContextSlotException;
use KaririCode\Observability\Exception\ExportException;
use KaririCode\Observability\Exception\InvalidMetricException;
use KaririCode\Observability\Exception\InvalidSecurityEventException;
use KaririCode\Observability\Exception\InvalidTraceContextException;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\Exception\ObservabilityException;
use KaririCode\Observability\Exception\ServiceResolutionException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every factory: registry code, contract family, and messages that never
 * carry a rejected value (Spec V4.3.3 E-047).
 */
final class ObservabilityExceptionTest extends TestCase
{
    /** Parameters that name things (classes, settings), never data a caller rejected. */
    private const array IDENTIFIER_PARAMETERS = [
        'exporter', 'handler', 'className', 'id', 'expected', 'interface', 'implementation', 'reason', 'setting', 'type', 'name',
    ];

    /** @return iterable<string, array{\Closure(): ObservabilityException, int, class-string}> */
    public static function factories(): iterable
    {
        yield 'trace id' => [static fn(): ObservabilityException => InvalidTraceContextException::invalidTraceId(), 8200, Validation::class];
        yield 'span id' => [static fn(): ObservabilityException => InvalidTraceContextException::invalidSpanId(), 8201, Validation::class];
        yield 'sampling ratio' => [static fn(): ObservabilityException => ConfigurationException::invalidSamplingRatio(), 8203, Configuration::class];
        yield 'discovery' => [static fn(): ObservabilityException => ConfigurationException::discoveryUnavailable(), 8204, Configuration::class];
        yield 'decorator' => [static fn(): ObservabilityException => ConfigurationException::decoratorUnsupported('I', 'C', 'final'), 8205, Configuration::class];
        yield 'decorator cache' => [static fn(): ObservabilityException => ConfigurationException::decoratorCacheUnwritable(), 8206, Configuration::class];
        yield 'not registered' => [static fn(): ObservabilityException => ConfigurationException::providerNotRegistered(), 8207, Configuration::class];
        yield 'setting' => [static fn(): ObservabilityException => ConfigurationException::invalidSetting('log rate'), 8208, Configuration::class];
        yield 'redaction' => [static fn(): ObservabilityException => ConfigurationException::redactionRequired(), 8215, Configuration::class];
        yield 'security event' => [static fn(): ObservabilityException => InvalidSecurityEventException::invalidType(), 8216, Validation::class];
        yield 'context slot' => [static fn(): ObservabilityException => ContextSlotException::typeMismatch('T'), 8209, Runtime::class];
        yield 'export' => [static fn(): ObservabilityException => ExportException::failed('X'), 8210, Runtime::class];
        yield 'stream' => [static fn(): ObservabilityException => ExportException::streamUnavailable(), 8214, Runtime::class];
        yield 'metric name' => [static fn(): ObservabilityException => InvalidMetricException::invalidName(), 8220, Validation::class];
        yield 'increment' => [static fn(): ObservabilityException => InvalidMetricException::negativeIncrement('n'), 8221, Validation::class];
        yield 'handler' => [static fn(): ObservabilityException => LogHandlerException::failed('H'), 8230, Runtime::class];
        yield 'target' => [static fn(): ObservabilityException => ServiceResolutionException::targetMissing('C'), 8241, ContainerFailure::class];
        yield 'entry type' => [static fn(): ObservabilityException => ServiceResolutionException::unexpectedType('id', 'T'), 8242, ContainerFailure::class];
    }

    /**
     * @param \Closure(): ObservabilityException $factory
     * @param class-string $family
     */
    #[DataProvider('factories')]
    public function testEachFactoryHasItsRegistryCodeAndFamily(\Closure $factory, int $code, string $family): void
    {
        $exception = $factory();

        self::assertInstanceOf(ExceptionInterface::class, $exception);
        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->getCode());
        self::assertNotSame('', $exception->getMessage());
    }

    public function testCodesAreUniqueAndInsideTheRegistryBlock(): void
    {
        $codes = array_map(static fn(array $case): int => $case[1], iterator_to_array(self::factories()));

        self::assertSame(array_values(array_unique($codes)), array_values($codes));
        foreach ($codes as $code) {
            self::assertGreaterThanOrEqual(8200, $code);
            self::assertLessThanOrEqual(8249, $code);
        }
    }

    public function testMessagesNeverEchoARejectedValue(): void
    {
        $checked = 0;
        foreach (glob(__DIR__ . '/../../../src/Exception/*.php') ?: [] as $file) {
            /** @var class-string<ObservabilityException> $className */
            $className = 'KaririCode\\Observability\\Exception\\' . basename($file, '.php');
            $class = new \ReflectionClass($className);
            foreach ($class->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                $arguments = array_map(static fn(\ReflectionParameter $parameter): string => "«{$parameter->getName()}»", $factory->getParameters());
                $exception = $factory->invoke(null, ...$arguments);
                self::assertInstanceOf(ObservabilityException::class, $exception);
                $checked++;

                foreach ($factory->getParameters() as $parameter) {
                    if (!in_array($parameter->getName(), self::IDENTIFIER_PARAMETERS, true)) {
                        self::assertStringNotContainsString("«{$parameter->getName()}»", $exception->getMessage(), "{$class->getShortName()}::{$factory->getName()}");
                    }
                }
            }
        }

        self::assertGreaterThanOrEqual(18, $checked, 'Every factory must be exercised');
    }

    public function testTheBaseCannotBeThrownOnItsOwn(): void
    {
        self::assertTrue(new \ReflectionClass(ObservabilityException::class)->isAbstract());
    }
}
