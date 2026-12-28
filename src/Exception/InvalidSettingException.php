<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;
use KaririCode\Observability\Enum\LogLevel;

/**
 * A setting that is out of range, of the wrong type, or names a binding the container lacks.
 *
 * Raised at construction or boot, never while recording telemetry, so a
 * misconfiguration surfaces once instead of as missing data later.
 * Family Configuration; code 8208 (ObCode::InvalidSetting).
 *
 * Preconditions: the named constructors take setting names, never the
 * rejected values, which may be secrets (a key, a DSN).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\LogRate;
 * use KaririCode\Observability\Exception\InvalidSettingException;
 *
 * try {
 *     new LogRate(perSecond: 0);
 * } catch (InvalidSettingException $refused) {
 *     assert($refused->setting === 'log rate');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-021, ADR-023, ADR-024; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class InvalidSettingException extends ConfigurationFailure
{
    /** The setting that is refused. */
    public private(set) string $setting = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::InvalidSetting, message: $message);
    }

    public static function outOfRange(string $setting): self
    {
        $invalid = new self("The {$setting} setting is out of range: see its docblock for the accepted values.");
        $invalid->setting = $setting;

        return $invalid;
    }

    public static function wrongType(string $setting, string $expected): self
    {
        $invalid = new self("The {$setting} setting has the wrong type: expected {$expected}.");
        $invalid->setting = $setting;

        return $invalid;
    }

    public static function unknownLogLevel(): self
    {
        $invalid = new self('The logging.level setting names no level: use one of ' . implode(', ', array_column(LogLevel::cases(), 'name')) . ', in any case.');
        $invalid->setting = 'logging.level';

        return $invalid;
    }

    public static function applicationLoggerMissing(): self
    {
        $missing = new self('logging.application_logger is on, but the container held no PSR-3 logger when ObservabilityServiceProvider::register() ran: bind the application\'s LoggerInterface first.');
        $missing->setting = 'logging.application_logger';

        return $missing;
    }
}
