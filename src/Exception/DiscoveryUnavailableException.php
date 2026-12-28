<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * Directory scanning was asked for without a class finder.
 *
 * The scanner reads classes through the finder that
 * instrumentation.discovery names; without one, it takes explicit classes.
 * Family Configuration; code 8204 (ObCode::DiscoveryUnavailable).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Exception\DiscoveryUnavailableException;
 * use KaririCode\Observability\Exception\ObCode;
 * use KaririCode\Observability\Integration\ClassDiscoveryScanner;
 *
 * try {
 *     (new ClassDiscoveryScanner(new ServiceInstrumentor()))->scan(['src']);
 * } catch (DiscoveryUnavailableException $refused) {
 *     assert($refused->errorCode === ObCode::DiscoveryUnavailable);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class DiscoveryUnavailableException extends ConfigurationFailure
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::DiscoveryUnavailable, message: $message);
    }

    public static function classFinderMissing(): self
    {
        return new self(
            'Directory scanning needs a class finder (instrumentation.discovery); pass explicit classes instead.',
        );
    }
}
