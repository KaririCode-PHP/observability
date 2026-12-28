<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A service whose signature a generated decorator cannot reproduce safely.
 *
 * Raised when the decorator is generated, before any call reaches it;
 * each named constructor states the part of the signature that is refused.
 * Family Configuration; code 8205 (ObCode::DecoratorUnsupported).
 *
 * Preconditions: the named constructors take class, method and parameter
 * names, never values.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\DecoratorSourceGenerator;
 * use KaririCode\Observability\Exception\DecoratorUnsupportedException;
 *
 * final class ReportService {}
 *
 * try {
 *     (new DecoratorSourceGenerator())->generate(ReportService::class, ReportService::class, []);
 * } catch (DecoratorUnsupportedException $refused) {
 *     assert($refused->interface === ReportService::class);   // not an interface
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class DecoratorUnsupportedException extends ConfigurationFailure
{
    /** The interface a decorator was asked to implement. */
    public private(set) string $interface = '';

    /** The class a decorator was asked to wrap. */
    public private(set) string $implementation = '';

    /** The method of that class that cannot be decorated; null when the refusal is about the class. */
    public private(set) ?string $method = null;

    /** The parameter of that method that cannot be decorated; null when the refusal names none. */
    public private(set) ?string $parameter = null;

    /** The generated class, or the reflection type, the refusal is about; null when it names none. */
    public private(set) ?string $className = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::DecoratorUnsupported, message: $message);
    }

    public static function targetNotAnInterface(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'the target type is not an interface.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function implementationNotOfInterface(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'the implementation does not implement the interface.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function implementationAnonymous(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'anonymous classes cannot be referenced by generated code.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function interfaceHasProperties(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'interface properties are not supported.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function methodReturnsByReference(string $interface, string $implementation, string $method): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "{$method}() returns by reference.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->method = $method;

        return $unsupported;
    }

    public static function instrumentedParameterByReference(string $interface, string $implementation, string $method, string $parameter): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "{$method}() is instrumented and takes \${$parameter} by reference.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->method = $method;
        $unsupported->parameter = $parameter;

        return $unsupported;
    }

    public static function reflectionTypeUnknown(string $interface, string $implementation, string $type): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "unknown reflection type {$type}.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $type;

        return $unsupported;
    }

    public static function staticReturnType(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'a `static` return type cannot be satisfied by a decorator.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function parentWithoutParentClass(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . '`parent` without a parent class.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function objectDefaultValue(string $interface, string $implementation): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . 'object default values other than enum cases are not supported.');
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;

        return $unsupported;
    }

    public static function decoratorNotOfInterface(string $interface, string $implementation, string $decorator): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "the generated {$decorator} does not implement the interface.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $decorator;

        return $unsupported;
    }

    public static function generatedClassMissing(string $interface, string $implementation, string $className): self
    {
        $unsupported = new self('Cannot decorate ' . self::quote($implementation) . ' as ' . self::quote($interface) . ': ' . "the generated file did not declare {$className}.");
        $unsupported->interface = $interface;
        $unsupported->implementation = $implementation;
        $unsupported->className = $className;

        return $unsupported;
    }
}
