<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Contract\Configuration\ConfigProvider;

/**
 * Declares the `observability.*` defaults and types to kariricode/configurator
 * through the ConfigProvider contract (kariricode/contract 2.9).
 *
 * The configurator layers files, environment overlays and overrides above
 * these defaults; ObservabilityServiceProvider::fromConfigReader() then
 * reads the merged values. Keys are relative to namespace().
 *
 * Preconditions: none; values the schema rejects are reported by the
 * configurator, before the provider reads them.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `$builder->withProvider(new ObservabilityConfigProvider());`
 *
 * References: Configurator ADR-007, ADR-012.
 *
 * @api
 */
final readonly class ObservabilityConfigProvider implements ConfigProvider
{
    #[\Override]
    public function namespace(): string
    {
        return 'observability';
    }

    /** @return array<string, mixed> */
    #[\Override]
    public function defaults(): array
    {
        return [
            'service_name'            => 'unknown',
            'service_version'         => '0.0.0',
            'environment'             => 'production',
            'logging.level'           => 'Debug',
            'logging.channel'         => 'app',
            'logging.redaction'       => true,
            'logging.stream'          => 'php://stderr',
            'logging.application_logger'      => false,
            'tracing.enabled'         => true,
            'tracing.sample_rate'     => 1.0,
            'tracing.batch_size'      => 512,
            'tracing.max_attributes'  => 128,
            'tracing.max_events'      => 128,
            'tracing.otlp_endpoint'   => '',
            'tracing.otlp_timeout_ms' => 10_000,
            'tracing.circuit_breaker' => false,
            'metrics.buckets'         => [],
        ];
    }

    /** @return array<string, string> */
    #[\Override]
    public function schema(): array
    {
        return [
            'service_name'            => 'string',
            'service_version'         => 'string',
            'environment'             => 'string',
            'logging.level'           => 'string',
            'logging.channel'         => 'string',
            'logging.redaction'       => 'bool',
            'logging.stream'          => 'string',
            'logging.application_logger'      => 'bool',
            'tracing.enabled'         => 'bool',
            'tracing.sample_rate'     => 'float',
            'tracing.batch_size'      => 'int',
            'tracing.max_attributes'  => 'int',
            'tracing.max_events'      => 'int',
            'tracing.otlp_endpoint'   => 'string',
            'tracing.otlp_timeout_ms' => 'int',
            'tracing.circuit_breaker' => 'bool',
            'metrics.buckets'         => 'array',
        ];
    }
}
