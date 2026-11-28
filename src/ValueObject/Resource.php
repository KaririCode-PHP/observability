<?php

declare(strict_types=1);

namespace KaririCode\Observability\ValueObject;

/**
 * Identifies the entity producing telemetry (service, host, runtime).
 *
 * Attached to every exported span, metric, and log so backends can
 * group and filter by service. Follows OpenTelemetry semantic
 * conventions for resource attributes.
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
        public string $sdkVersion = '4.0.0',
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
