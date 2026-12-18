<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * Log redaction was turned off in production.
 *
 * Family Configuration; code 8215 (ObCode::RedactionRequired).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: logging.redaction = false with the production environment throws
 * disabledInProduction().
 *
 * References: ADR-010, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class RedactionRequiredException extends ConfigurationFailure
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::RedactionRequired, message: $message);
    }

    public static function disabledInProduction(): self
    {
        return new self('Log redaction cannot be disabled in production: remove logging.redaction = false.');
    }
}
