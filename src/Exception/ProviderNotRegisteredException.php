<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * The provider booted before it was registered with a container.
 *
 * Family Configuration; code 8207 (ObCode::ProviderNotRegistered).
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
 * use KaririCode\Observability\Exception\ObCode;
 * use KaririCode\Observability\Exception\ProviderNotRegisteredException;
 * use KaririCode\Observability\Provider\ObservabilityServiceProvider;
 *
 * try {
 *     (new ObservabilityServiceProvider())->boot();
 * } catch (ProviderNotRegisteredException $refused) {
 *     assert($refused->errorCode === ObCode::ProviderNotRegistered);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-011, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class ProviderNotRegisteredException extends ConfigurationFailure
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ProviderNotRegistered, message: $message);
    }

    public static function bootBeforeRegister(): self
    {
        return new self('boot() ran before register(): register the provider with a BindableContainer first.');
    }
}
