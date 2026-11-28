<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Observability is configured or wired in a way that cannot work.
 *
 * Raised at construction or boot, never while recording telemetry, so a
 * misconfiguration surfaces once instead of as missing data later.
 *
 * Example: `new TraceIdRatioSampler(1.5)` throws invalidSamplingRatio().
 */
final class ConfigurationException extends ObservabilityException implements Configuration
{
    public static function invalidSamplingRatio(): self
    {
        return new self('Sampling ratio must be within [0.0, 1.0].', 8203);
    }

    public static function discoveryUnavailable(): self
    {
        return new self(
            'Directory scanning needs a class finder (instrumentation.discovery); pass explicit classes instead.',
            8204,
        );
    }

    public static function decoratorUnsupported(string $interface, string $implementation, string $reason): self
    {
        return new self("Cannot decorate {$implementation} as {$interface}: {$reason}.", 8205);
    }

    public static function decoratorCacheUnwritable(): self
    {
        return new self(
            'The decorator cache directory is missing or not writable: set instrumentation.cache_dir '
            . 'to a directory only the deploy/runtime user can write.',
            8206,
        );
    }

    public static function invalidSetting(string $setting): self
    {
        return new self("The {$setting} setting is out of range: see its docblock for the accepted values.", 8208);
    }

    public static function redactionRequired(): self
    {
        return new self('Log redaction cannot be disabled in production: remove logging.redaction = false.', 8215);
    }

    public static function providerNotRegistered(): self
    {
        return new self('boot() ran before register(): register the provider with a BindableContainer first.', 8207);
    }
}
