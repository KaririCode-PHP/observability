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

    public static function decoratorUnsupported(string $interface, string $implementation, string $reason): self
    {
        return new self(ObCode::DecoratorUnsupported, "Cannot decorate {$implementation} as {$interface}: {$reason}.");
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
        return new self(ObCode::InvalidSetting, "The {$setting} setting is out of range: see its docblock for the accepted values.");
    }

    public static function redactionRequired(): self
    {
        return new self(ObCode::RedactionRequired, 'Log redaction cannot be disabled in production: remove logging.redaction = false.');
    }

    public static function providerNotRegistered(): self
    {
        return new self(ObCode::ProviderNotRegistered, 'boot() ran before register(): register the provider with a BindableContainer first.');
    }
}
