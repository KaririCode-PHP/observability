<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\Enum\LogLevel;

/**
 * Structured logging interface aligned with PSR-3 severity levels.
 *
 * All log calls auto-correlate with the active trace context when available.
 * Implementations must never throw — logging failures degrade silently.
 */
interface Logger
{
    /** @param array<string, mixed> $context */
    public function log(LogLevel $level, string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function emergency(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function alert(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function critical(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function notice(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void;

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void;
}
