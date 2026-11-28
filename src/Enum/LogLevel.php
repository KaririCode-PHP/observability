<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * PSR-3 log severity levels as a pure enum.
 *
 * Ordering follows RFC 5424 syslog severity: Emergency (highest) → Debug (lowest).
 * Pure enum per Spec V4.3.3 E-003 — no backing type needed since no external
 * serialization contract exists; DDL/wire mapping uses name() directly.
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
