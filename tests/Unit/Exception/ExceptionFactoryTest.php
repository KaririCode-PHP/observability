<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\ConfigurationException as ConfigurationFailure;
use KaririCode\Exception\ContainerException;
use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\ValidationException;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Exception\ContextSlotException;
use KaririCode\Observability\Exception\ExportException;
use KaririCode\Observability\Exception\InvalidMetricException;
use KaririCode\Observability\Exception\InvalidSecurityEventException;
use KaririCode\Observability\Exception\InvalidTraceContextException;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\Exception\ObCode;
use KaririCode\Observability\Exception\ServiceResolutionException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every factory: its ObCode case and `[OB_code]` prefix, its contract
 * family, and messages that never carry a rejected value (Spec V4.3.3
 * E-047). ADR-021.
 */
final class ExceptionFactoryTest extends TestCase
{
    /** Parameters that name things (classes, settings), never data a caller rejected. */
    private const array IDENTIFIER_PARAMETERS = [
        'exporter', 'handler', 'className', 'id', 'expected', 'interface', 'implementation', 'reason', 'setting', 'type', 'name',
    ];

    /** @return iterable<string, array{\Closure(): (ConfigurationFailure|ContainerException|RuntimeException|ValidationException), ObCode, class-string}> */
    public static function factories(): iterable
    {
        yield 'trace id' => [static fn(): InvalidTraceContextException => InvalidTraceContextException::invalidTraceId(), ObCode::InvalidTraceId, Validation::class];
        yield 'span id' => [static fn(): InvalidTraceContextException => InvalidTraceContextException::invalidSpanId(), ObCode::InvalidSpanId, Validation::class];
        yield 'sampling ratio' => [static fn(): ConfigurationException => ConfigurationException::invalidSamplingRatio(), ObCode::InvalidSamplingRatio, Configuration::class];
        yield 'discovery' => [static fn(): ConfigurationException => ConfigurationException::discoveryUnavailable(), ObCode::DiscoveryUnavailable, Configuration::class];
        yield 'decorator' => [static fn(): ConfigurationException => ConfigurationException::decoratorUnsupported('I', 'C', 'final'), ObCode::DecoratorUnsupported, Configuration::class];
        yield 'decorator cache' => [static fn(): ConfigurationException => ConfigurationException::decoratorCacheUnwritable(), ObCode::DecoratorCacheUnwritable, Configuration::class];
        yield 'not registered' => [static fn(): ConfigurationException => ConfigurationException::providerNotRegistered(), ObCode::ProviderNotRegistered, Configuration::class];
        yield 'setting' => [static fn(): ConfigurationException => ConfigurationException::invalidSetting('log rate'), ObCode::InvalidSetting, Configuration::class];
        yield 'redaction' => [static fn(): ConfigurationException => ConfigurationException::redactionRequired(), ObCode::RedactionRequired, Configuration::class];
        yield 'security event' => [static fn(): InvalidSecurityEventException => InvalidSecurityEventException::invalidType(), ObCode::InvalidSecurityEventType, Validation::class];
        yield 'context slot' => [static fn(): ContextSlotException => ContextSlotException::typeMismatch('T'), ObCode::ContextSlotTypeMismatch, Runtime::class];
        yield 'export' => [static fn(): ExportException => ExportException::failed('X'), ObCode::ExportFailed, Runtime::class];
        yield 'stream' => [static fn(): ExportException => ExportException::streamUnavailable(), ObCode::ExportStreamUnavailable, Runtime::class];
        yield 'metric name' => [static fn(): InvalidMetricException => InvalidMetricException::invalidName(), ObCode::InvalidMetricName, Validation::class];
        yield 'increment' => [static fn(): InvalidMetricException => InvalidMetricException::negativeIncrement('n'), ObCode::NegativeIncrement, Validation::class];
        yield 'handler' => [static fn(): LogHandlerException => LogHandlerException::failed('H'), ObCode::LogHandlerFailed, Runtime::class];
        yield 'target' => [static fn(): ServiceResolutionException => ServiceResolutionException::targetMissing('C'), ObCode::ServiceTargetMissing, ContainerFailure::class];
        yield 'entry type' => [static fn(): ServiceResolutionException => ServiceResolutionException::unexpectedType('id', 'T'), ObCode::UnexpectedServiceType, ContainerFailure::class];
    }

    /**
     * @param \Closure(): (ConfigurationFailure|ContainerException|RuntimeException|ValidationException) $factory
     * @param class-string $family
     */
    #[DataProvider('factories')]
    public function testEachFactoryCarriesItsCodeAndFamily(\Closure $factory, ObCode $code, string $family): void
    {
        $exception = $factory();

        self::assertInstanceOf(ExceptionInterface::class, $exception);
        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertStringStartsWith(sprintf('[OB_%d] ', $code->value), $exception->getMessage());
    }

    public function testEveryCodeHasExactlyOneFactory(): void
    {
        $used = array_map(static fn(array $case): int => $case[1]->value, array_values(iterator_to_array(self::factories())));
        $declared = array_map(static fn(ObCode $code): int => $code->value, ObCode::cases());
        sort($used);
        sort($declared);

        self::assertSame($declared, $used);
    }

    public function testTheCodeTableIsBlock8200To8249UnderTheOBPrefix(): void
    {
        self::assertSame('OB', ObCode::prefix());
        self::assertSame([8200, 8249], [ObCode::block()->first, ObCode::block()->last]);

        foreach (ObCode::cases() as $code) {
            self::assertTrue(ObCode::block()->contains($code->value), $code->name);
        }
    }

    public function testMessagesNeverEchoARejectedValue(): void
    {
        $checked = 0;
        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            /** @var class-string $className */
            $className = 'KaririCode\\Observability\\Exception\\' . basename($file, '.php');
            $class = new \ReflectionClass($className);
            foreach ($class->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                if (!$factory->isPublic() || $factory->class !== $className) {
                    continue; // quote() and the other helpers of the kariricode/exception base
                }
                $arguments = array_map(static fn(\ReflectionParameter $parameter): string => "«{$parameter->getName()}»", $factory->getParameters());
                $exception = $factory->invoke(null, ...$arguments);
                self::assertInstanceOf(ExceptionInterface::class, $exception);
                $checked++;

                foreach ($factory->getParameters() as $parameter) {
                    if (!in_array($parameter->getName(), self::IDENTIFIER_PARAMETERS, true)) {
                        self::assertStringNotContainsString("«{$parameter->getName()}»", $exception->getMessage(), "{$class->getShortName()}::{$factory->getName()}");
                    }
                }
            }
        }

        self::assertSame(count(ObCode::cases()), $checked, 'Every factory must be exercised');
    }
}
