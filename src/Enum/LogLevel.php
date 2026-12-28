<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * The eight RFC 5424 severities as a pure enum, from Emergency (most severe)
 * to Debug.
 *
 * severity() gives the RFC 5424 number (0 for Emergency, 7 for Debug), and
 * isAtLeast() compares two levels, which is how loggers apply a minimum
 * level. Pure enum per Spec V4.3.3 E-003: PSR-3's string levels are mapped
 * by LoggerAdapter at the boundary.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Enum\LogLevel;
 *
 * assert(LogLevel::Warning->isAtLeast(LogLevel::Info));
 * assert(!LogLevel::Debug->isAtLeast(LogLevel::Info));
 * assert(LogLevel::Emergency->severity() === 0);   // RFC 5424: lower is more severe
 * ```
 *
 * References: RFC 5424 §6.2.1; PSR-3; ADR-014.
 *
 * @api
 */
enum LogLevel
{
    case Emergency;
    case Alert;
    case Critical;
    case Error;
    case Warning;
    case Notice;
    case Info;
    case Debug;

    /** RFC 5424 numeric severity (0 = highest). */
    public function severity(): int
    {
        return match ($this) {
            self::Emergency => 0,
            self::Alert     => 1,
            self::Critical  => 2,
            self::Error     => 3,
            self::Warning   => 4,
            self::Notice    => 5,
            self::Info      => 6,
            self::Debug     => 7,
        };
    }

    public function isAtLeast(self $threshold): bool
    {
        return $this->severity() <= $threshold->severity();
    }
}
