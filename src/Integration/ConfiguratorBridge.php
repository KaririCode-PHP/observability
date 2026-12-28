<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;

/**
 * Builds observability from kariricode/configurator — or any key reader —
 * without depending on it.
 *
 * The configurator learns the defaults through ObservabilityConfigProvider
 * (contract ConfigProvider); this bridge reads the merged values back
 * through a typed closure, so no duck typing is involved (Spec V4.3.3 §31).
 *
 * Preconditions: the reader returns the value of an `observability.*` key,
 * or the default it is given; a value of another type raises
 * InvalidSettingException, and one out of range the provider's own failure,
 * such as InvalidSettingException or InvalidSamplingRatioException.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none beyond building the provider and its objects.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Integration\ConfiguratorBridge;
 *
 * $settings = [
 *     'observability.service_name' => 'checkout',
 *     'observability.logging.level' => 'warning',
 * ];
 *
 * $provider = ConfiguratorBridge::providerFromConfigReader(
 *     static fn(string $key, mixed $default): mixed => $settings[$key] ?? $default,
 * );
 *
 * assert($provider->resourceFactory()->serviceName === 'checkout');
 * ```
 *
 * References: Configurator ADR-007, ADR-012.
 *
 * @phpstan-import-type ProviderConfig from ObservabilityServiceProvider
 *
 * @api
 */
final class ConfiguratorBridge
{
    /** @param \Closure(string, mixed): mixed $read receives `observability.*` keys and a default */
    public static function createFromConfigReader(\Closure $read): Observability
    {
        return self::providerFromConfigReader($read)->observabilityFactory();
    }

    /** @param \Closure(string, mixed): mixed $read */
    public static function providerFromConfigReader(\Closure $read): ObservabilityServiceProvider
    {
        return ObservabilityServiceProvider::fromConfigReader($read);
    }

    /** @param ProviderConfig $config */
    public static function createFromConfig(array $config): Observability
    {
        return new ObservabilityServiceProvider($config)->observabilityFactory();
    }
}
