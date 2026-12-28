<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A sampling ratio outside [0.0, 1.0].
 *
 * Raised when the sampler is built, never while sampling.
 * Family Configuration; code 8203 (ObCode::InvalidSamplingRatio).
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
 * use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
 * use KaririCode\Observability\Exception\InvalidSamplingRatioException;
 * use KaririCode\Observability\Exception\ObCode;
 *
 * try {
 *     new TraceIdRatioSampler(1.5);
 * } catch (InvalidSamplingRatioException $refused) {
 *     assert($refused->errorCode === ObCode::InvalidSamplingRatio);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class InvalidSamplingRatioException extends ConfigurationFailure
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::InvalidSamplingRatio, message: $message);
    }

    public static function outsideUnitInterval(): self
    {
        return new self('Sampling ratio must be within [0.0, 1.0].');
    }
}
