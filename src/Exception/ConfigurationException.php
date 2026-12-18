<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * Observability is configured or wired in a way that cannot work.
 *
 * Raised at construction or boot, never while recording telemetry, so a
 * misconfiguration surfaces once instead of as missing data later.
 * Family Configuration; codes 8203–8208 and 8215 (ObCode).
 *
 * Preconditions: factories take setting names and class names, never the
 * rejected values, which may be secrets (a key, a DSN).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `new TraceIdRatioSampler(1.5)` throws invalidSamplingRatio().
 *
 * References: ADR-021; Spec V4.3.3 §8.4, E-047.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationFailure
{
    /** The setting that is out of range. */
    public private(set) ?string $setting = null;

    /** The interface a decorator was asked to implement. */
    public private(set) ?string $interface = null;

    /** The class a decorator was asked to wrap. */
    public private(set) ?string $implementation = null;

    /** The method of that class that cannot be decorated. */
    public private(set) ?string $method = null;

    /** The parameter of that method that cannot be decorated. */
    public private(set) ?string $parameter = null;

    /** The generated class, or the reflection type, the refusal is about. */
    public private(set) ?string $className = null;

    private function __construct(ObCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidSamplingRatio(): self
    {
        return new self(ObCode::InvalidSamplingRatio, 'Sampling ratio must be within [0.0, 1.0].');
    }

    public static function discoveryUnavailable(): self
    {
        return new self(
            ObCode::DiscoveryUnavailable,
            'Directory scanning needs a class finder (instrumentation.discovery); pass explicit classes instead.',
        );
    }

    public static function targetNotAnInterface(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'the target type is not an interface.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function implementationNotOfInterface(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'the implementation does not implement the interface.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function implementationAnonymous(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'anonymous classes cannot be referenced by generated code.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function interfaceHasProperties(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'interface properties are not supported.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function methodReturnsByReference(string $interface, string $implementation, string $method): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "{$method}() returns by reference.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->method = $method;

        return $unsupported;
    }

    public static function instrumentedParameterByReference(string $interface, string $implementation, string $method, string $parameter): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "{$method}() is instrumented and takes \${$parameter} by reference.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->method = $method;
        $unsupported->parameter = $parameter;

        return $unsupported;
    }

    public static function reflectionTypeUnknown(string $interface, string $implementation, string $type): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "unknown reflection type {$type}.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $type;

        return $unsupported;
    }

    public static function staticReturnType(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'a `static` return type cannot be satisfied by a decorator.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function parentWithoutParentClass(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . '`parent` without a parent class.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function objectDefaultValue(string $interface, string $implementation): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'object default values other than enum cases are not supported.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function decoratorNotOfInterface(string $interface, string $implementation, string $decorator): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "the generated {$decorator} does not implement the interface.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $decorator;

        return $unsupported;
    }

    public static function generatedClassMissing(string $interface, string $implementation, string $className): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, 'Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "the generated file did not declare {$className}.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $className;

        return $unsupported;
    }

    public static function decoratorCacheUnwritable(): self
    {
        return new self(
            ObCode::DecoratorCacheUnwritable,
            'The decorator cache directory is missing or not writable: set instrumentation.cache_dir '
            . 'to a directory only the deploy/runtime user can write.',
        );
    }

    public static function invalidSetting(string $setting): self
    {
        $invalid = new self(ObCode::InvalidSetting, "The {$setting} setting is out of range: see its docblock for the accepted values.");
        $invalid->setting = $setting;

        return $invalid;
    }

    public static function applicationLoggerMissing(): self
    {
        $missing = new self(ObCode::InvalidSetting, 'logging.application_logger is on, but the container held no PSR-3 logger when ObservabilityServiceProvider::register() ran: bind the application\'s LoggerInterface first.');
        $missing->setting = 'logging.application_logger';

        return $missing;
    }

    public static function redactionRequired(): self
    {
        return new self(ObCode::RedactionRequired, 'Log redaction cannot be disabled in production: remove logging.redaction = false.');
    }

    public static function providerNotRegistered(): self
    {
        return new self(ObCode::ProviderNotRegistered, 'boot() ran before register(): register the provider with a BindableContainer first.');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as methodReturnsByReference() (Specification 4.8.1 §8.4; ADR-022).
     */
    public static function decoratorUnsupported(string $interface, string $implementation, string $reason): self
    {
        $unsupported = new self(ObCode::DecoratorUnsupported, "Cannot decorate {$implementation} as {$interface}: {$reason}.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }
}
