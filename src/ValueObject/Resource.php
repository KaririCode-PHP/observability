<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

use KaririCode\Observability\Core\PackageVersion;

/**
 * The entity that produces the telemetry — service, version,
 * environment, host, runtime — attached to everything exported so
 * backends can group and filter by service.
 *
 * toAttributes() uses the OpenTelemetry resource semantic conventions
 * (service.name, deployment.environment, host.name, telemetry.sdk.*);
 * detect() fills the host name and OS family from the running process.
 *
 * Preconditions: the service name is stable across deploys, since
 * backends key dashboards on it.
 *
 * Thread-safety: immutable.
 *
 * Side effects: detect() reads the host name.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\ValueObject\Resource;
 *
 * $resource = Resource::detect('checkout', '2.3.1', 'staging');
 *
 * $attributes = $resource->toAttributes();
 *
 * assert($attributes['service.name'] === 'checkout');
 * assert($attributes['deployment.environment'] === 'staging');
 * ```
 *
 * References: OpenTelemetry resource semantic conventions; ADR-003.
 *
 * @api
 */
final readonly class Resource
{
    /**
     * @param array<string, string> $attributes Extra resource attributes.
     */
    public function __construct(
        public string $serviceName,
        public string $serviceVersion = '0.0.0',
        public string $environment = 'production',
        public string $hostName = '',
        public string $osType = '',
        public string $sdkName = 'kariricode-observability',
        public string $sdkVersion = PackageVersion::CURRENT,
        public array $attributes = [],
    ) {}

    public static function detect(string $serviceName, string $serviceVersion = '0.0.0', string $environment = 'production'): self
    {
        return new self(
            serviceName: $serviceName,
            serviceVersion: $serviceVersion,
            environment: $environment,
            hostName: self::hostName(),
            osType: PHP_OS_FAMILY,
        );
    }

    /** @return array<string, string> Merged attributes with semantic convention keys. */
    public function toAttributes(): array
    {
        return array_merge([
            'service.name'        => $this->serviceName,
            'service.version'     => $this->serviceVersion,
            'deployment.environment' => $this->environment,
            'host.name'           => $this->hostName,
            'os.type'             => $this->osType,
            'telemetry.sdk.name'  => $this->sdkName,
            'telemetry.sdk.version' => $this->sdkVersion,
        ], $this->attributes);
    }

    private static function hostName(): string
    {
        $host = gethostname();

        return $host === false || $host === '' ? 'unknown' : $host;
    }
}
