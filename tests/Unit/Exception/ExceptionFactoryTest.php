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
use PHPUnit\Framework\Attributes\Test;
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
        'exporter', 'handler', 'className', 'id', 'expected', 'interface', 'implementation', 'reason', 'setting', 'type', 'name', 'method', 'parameter', 'decorator',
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
     * The full message of each factory that quotes a name, so a change to its
     * wording is a change the tests see (§19.4).
     *
     * @return iterable<string, array{\Closure(): \Throwable, string}>
     */
    public static function messages(): iterable
    {
        yield 'decorator cache' => [static fn(): \Throwable => ConfigurationException::decoratorCacheUnwritable(), '[OB_8206] The decorator cache directory is missing or not writable: set instrumentation.cache_dir to a directory only the deploy/runtime user can write.'];
        yield 'decorator, deprecated' => [static fn(): \Throwable => ConfigurationException::decoratorUnsupported('I', 'C', 'final'), '[OB_8205] Cannot decorate C as I: final.'];
        yield 'context slot' => [static fn(): \Throwable => ContextSlotException::typeMismatch('App\\Span'), '[OB_8209] The value stored under "App\\\\Span" is not an instance of that type.'];
        yield 'export' => [static fn(): \Throwable => ExportException::failed('App\\Exporter'), '[OB_8210] Export through "App\\\\Exporter" failed; the retry policy or circuit breaker decides what follows.'];
        yield 'increment' => [static fn(): \Throwable => InvalidMetricException::negativeIncrement('orders_total'), '[OB_8221] Counter "orders_total" received a negative increment; counters only grow.'];
        yield 'handler' => [static fn(): \Throwable => LogHandlerException::failed('FileHandler'), '[OB_8230] "FileHandler" cannot open its destination: check the configured path and permissions.'];
        yield 'target' => [static fn(): \Throwable => ServiceResolutionException::targetMissing('App\\Orders'), '[OB_8241] The container returned no object for instrumented service "App\\\\Orders".'];
        yield 'entry type' => [static fn(): \Throwable => ServiceResolutionException::unexpectedType('storage', 'App\\Storage'), '[OB_8242] The container entry "storage" is not a "App\\\\Storage".'];
        yield 'application logger' => [static fn(): \Throwable => ConfigurationException::applicationLoggerMissing(), '[OB_8208] logging.application_logger is on, but the container held no PSR-3 logger when ObservabilityServiceProvider::register() ran: bind the application\'s LoggerInterface first.'];
    }

    /**
     * @param \Closure(): \Throwable $factory
     */
    #[DataProvider('messages')]
    #[Test]
    public function eachFactoryWritesItsMessage(\Closure $factory, string $message): void
    {
        self::assertSame($message, $factory()->getMessage());
    }

    /**
     * The rules a decorator refuses with 8205, one named constructor each (Specification 4.8.1 §8.4; ADR-022).
     *
     * @return iterable<string, array{\Closure(): ConfigurationException, string}>
     */
    public static function decoratorRules(): iterable
    {
        yield 'targetNotAnInterface' => [static fn(): ConfigurationException => ConfigurationException::targetNotAnInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": the target type is not an interface.'];
        yield 'implementationNotOfInterface' => [static fn(): ConfigurationException => ConfigurationException::implementationNotOfInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": the implementation does not implement the interface.'];
        yield 'implementationAnonymous' => [static fn(): ConfigurationException => ConfigurationException::implementationAnonymous(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": anonymous classes cannot be referenced by generated code.'];
        yield 'interfaceHasProperties' => [static fn(): ConfigurationException => ConfigurationException::interfaceHasProperties(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": interface properties are not supported.'];
        yield 'methodReturnsByReference' => [static fn(): ConfigurationException => ConfigurationException::methodReturnsByReference(interface: 'App\\Orders', implementation: 'App\\DbOrders', method: 'place'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": place() returns by reference.'];
        yield 'instrumentedParameterByReference' => [static fn(): ConfigurationException => ConfigurationException::instrumentedParameterByReference(interface: 'App\\Orders', implementation: 'App\\DbOrders', method: 'place', parameter: 'order'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": place() is instrumented and takes $order by reference.'];
        yield 'reflectionTypeUnknown' => [static fn(): ConfigurationException => ConfigurationException::reflectionTypeUnknown(interface: 'App\\Orders', implementation: 'App\\DbOrders', type: 'ReflectionType'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": unknown reflection type ReflectionType.'];
        yield 'staticReturnType' => [static fn(): ConfigurationException => ConfigurationException::staticReturnType(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": a `static` return type cannot be satisfied by a decorator.'];
        yield 'parentWithoutParentClass' => [static fn(): ConfigurationException => ConfigurationException::parentWithoutParentClass(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": `parent` without a parent class.'];
        yield 'objectDefaultValue' => [static fn(): ConfigurationException => ConfigurationException::objectDefaultValue(interface: 'App\\Orders', implementation: 'App\\DbOrders'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": object default values other than enum cases are not supported.'];
        yield 'decoratorNotOfInterface' => [static fn(): ConfigurationException => ConfigurationException::decoratorNotOfInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders', decorator: 'Gen\\OrdersDecorator'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": the generated Gen\\OrdersDecorator does not implement the interface.'];
        yield 'generatedClassMissing' => [static fn(): ConfigurationException => ConfigurationException::generatedClassMissing(interface: 'App\\Orders', implementation: 'App\\DbOrders', className: 'Gen\\OrdersDecorator'), '[OB_8205] Cannot decorate "App\\\\DbOrders" as "App\\\\Orders": the generated file did not declare Gen\\OrdersDecorator.'];
    }

    /**
     * @param \Closure(): ConfigurationException $factory
     */
    #[DataProvider('decoratorRules')]
    #[Test]
    public function eachDecoratorRuleStatesItsCase(\Closure $factory, string $message): void
    {
        $exception = $factory();

        self::assertSame(ObCode::DecoratorUnsupported, $exception->errorCode);
        self::assertSame($message, $exception->getMessage());
    }

    /**
     * What a handler reads instead of the message (Specification 4.8.1 §8.4; ADR-022).
     *
     * @return iterable<string, array{\Closure(): \Throwable, array<string, mixed>}>
     */
    public static function failureData(): iterable
    {
        yield 'targetNotAnInterface' => [static fn(): \Throwable => ConfigurationException::targetNotAnInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'implementationNotOfInterface' => [static fn(): \Throwable => ConfigurationException::implementationNotOfInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'implementationAnonymous' => [static fn(): \Throwable => ConfigurationException::implementationAnonymous(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'interfaceHasProperties' => [static fn(): \Throwable => ConfigurationException::interfaceHasProperties(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'methodReturnsByReference' => [static fn(): \Throwable => ConfigurationException::methodReturnsByReference(interface: 'App\\Orders', implementation: 'App\\DbOrders', method: 'place'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders', 'method' => 'place']];
        yield 'instrumentedParameterByReference' => [static fn(): \Throwable => ConfigurationException::instrumentedParameterByReference(interface: 'App\\Orders', implementation: 'App\\DbOrders', method: 'place', parameter: 'order'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders', 'method' => 'place', 'parameter' => 'order']];
        yield 'reflectionTypeUnknown' => [static fn(): \Throwable => ConfigurationException::reflectionTypeUnknown(interface: 'App\\Orders', implementation: 'App\\DbOrders', type: 'ReflectionType'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders', 'className' => 'ReflectionType']];
        yield 'staticReturnType' => [static fn(): \Throwable => ConfigurationException::staticReturnType(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'parentWithoutParentClass' => [static fn(): \Throwable => ConfigurationException::parentWithoutParentClass(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'objectDefaultValue' => [static fn(): \Throwable => ConfigurationException::objectDefaultValue(interface: 'App\\Orders', implementation: 'App\\DbOrders'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders']];
        yield 'decoratorNotOfInterface' => [static fn(): \Throwable => ConfigurationException::decoratorNotOfInterface(interface: 'App\\Orders', implementation: 'App\\DbOrders', decorator: 'Gen\\OrdersDecorator'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders', 'className' => 'Gen\\OrdersDecorator']];
        yield 'generatedClassMissing' => [static fn(): \Throwable => ConfigurationException::generatedClassMissing(interface: 'App\\Orders', implementation: 'App\\DbOrders', className: 'Gen\\OrdersDecorator'), ['interface' => 'App\\Orders', 'implementation' => 'App\\DbOrders', 'className' => 'Gen\\OrdersDecorator']];
        yield 'invalidSetting' => [static fn(): \Throwable => ConfigurationException::invalidSetting('log rate'), ['setting' => 'log rate']];
        yield 'applicationLoggerMissing' => [static fn(): \Throwable => ConfigurationException::applicationLoggerMissing(), ['setting' => 'logging.application_logger']];
        yield 'typeMismatch' => [static fn(): \Throwable => ContextSlotException::typeMismatch('App\\Span'), ['type' => 'App\\Span']];
        yield 'failed export' => [static fn(): \Throwable => ExportException::failed('App\\Exporter'), ['exporter' => 'App\\Exporter']];
        yield 'negativeIncrement' => [static fn(): \Throwable => InvalidMetricException::negativeIncrement('orders_total'), ['metric' => 'orders_total']];
        yield 'failed handler' => [static fn(): \Throwable => LogHandlerException::failed('FileHandler'), ['handler' => 'FileHandler']];
        yield 'targetMissing' => [static fn(): \Throwable => ServiceResolutionException::targetMissing('App\\Orders'), ['serviceId' => 'App\\Orders']];
        yield 'unexpectedType' => [static fn(): \Throwable => ServiceResolutionException::unexpectedType('storage', 'App\\Storage'), ['serviceId' => 'storage', 'expectedType' => 'App\\Storage']];
    }

    /**
     * @param \Closure(): \Throwable $build
     * @param array<string, mixed>     $data
     */
    #[DataProvider('failureData')]
    #[Test]
    public function eachFailureCarriesItsData(\Closure $build, array $data): void
    {
        $failure = $build();
        $carried = [];

        foreach (new \ReflectionObject($failure)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($failure);

            if ($property->getDeclaringClass()->getName() === $failure::class && null !== $value && '' !== $value && [] !== $value) {
                $carried[$property->getName()] = $value;
            }
        }

        self::assertSame($data, $carried);
    }

    #[Test]
    public function theDecoratorFactoryThatTakesATextIsDeprecated(): void
    {
        self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod(ConfigurationException::class, 'decoratorUnsupported')->getDocComment());
    }

    /**
     * @param \Closure(): (ConfigurationFailure|ContainerException|RuntimeException|ValidationException) $factory
     * @param class-string $family
     */
    #[DataProvider('factories')]
    #[Test]
    public function eachFactoryCarriesItsCodeAndFamily(\Closure $factory, ObCode $code, string $family): void
    {
        $exception = $factory();

        self::assertInstanceOf(ExceptionInterface::class, $exception);
        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertStringStartsWith(sprintf('[OB_%d] ', $code->value), $exception->getMessage());
    }

    #[Test]
    public function everyCodeHasExactlyOneFactory(): void
    {
        $used = array_map(static fn(array $case): int => $case[1]->value, array_values(iterator_to_array(self::factories())));
        $declared = array_map(static fn(ObCode $code): int => $code->value, ObCode::cases());
        sort($used);
        sort($declared);

        self::assertSame($declared, $used);
    }

    #[Test]
    public function theCodeTableIsBlock8200To8249UnderTheOBPrefix(): void
    {
        self::assertSame('OB', ObCode::prefix());
        self::assertSame([8200, 8249], [ObCode::block()->first, ObCode::block()->last]);

        foreach (ObCode::cases() as $code) {
            self::assertTrue(ObCode::block()->contains($code->value), $code->name);
        }
    }

    #[Test]
    public function messagesNeverEchoARejectedValue(): void
    {
        $checked = [];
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
                $checked[$exception->getCode()] = true;

                foreach ($factory->getParameters() as $parameter) {
                    if (!in_array($parameter->getName(), self::IDENTIFIER_PARAMETERS, true)) {
                        self::assertStringNotContainsString("«{$parameter->getName()}»", $exception->getMessage(), "{$class->getShortName()}::{$factory->getName()}");
                    }
                }
            }
        }

        self::assertCount(count(ObCode::cases()), $checked, 'Every code must have a factory that is exercised');
    }
}
