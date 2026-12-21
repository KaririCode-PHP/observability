<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Metrics;

use KaririCode\Observability\Configuration\ObservabilityConfigProvider;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Exception\NegativeIncrementException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DefaultBucketsTest extends TestCase
{
    #[Test]
    public function defaultHistogramBucketsFollowThePrometheusClientDefaults(): void
    {
        $registry = new MetricRegistry();
        $registry->histogram('latency_seconds', 0.3);

        $histogram = array_values($registry->collect()->histograms)[0] ?? self::fail('One histogram expected');
        self::assertSame(
            ['0.005', '0.01', '0.025', '0.05', '0.075', '0.1', '0.25', '0.5', '0.75', '1', '2.5', '5', '7.5', '10', '+Inf'],
            array_map(strval(...), array_keys($histogram->buckets())),
        );
    }

    #[Test]
    public function aZeroIncrementIsAcceptedAndANegativeOneIsNot(): void
    {
        $registry = new MetricRegistry();
        $registry->increment('jobs_total', 0.0);
        self::assertSame(0.0, array_values($registry->collect()->counters)[0]->value());

        $this->expectException(NegativeIncrementException::class);
        $this->expectExceptionCode(8221);
        $registry->increment('jobs_total', -0.001);
    }

    #[Test]
    public function theConfigProviderDefaultsAndSchemaArePinned(): void
    {
        $provider = new ObservabilityConfigProvider();

        self::assertSame([
            'service_name' => 'unknown', 'service_version' => '0.0.0', 'environment' => 'production',
            'logging.level' => 'Debug', 'logging.channel' => 'app', 'logging.redaction' => true, 'logging.stream' => 'php://stderr',
            'logging.application_logger' => false,
            'tracing.enabled' => true, 'tracing.sample_rate' => 1.0, 'tracing.batch_size' => 512,
            'tracing.max_attributes' => 128, 'tracing.max_events' => 128, 'tracing.otlp_endpoint' => '',
            'tracing.otlp_timeout_ms' => 10_000, 'tracing.circuit_breaker' => false,
            'tracing.cb_threshold' => 5, 'tracing.cb_cooldown' => 30, 'metrics.buckets' => [],
        ], $provider->defaults());
        self::assertSame([
            'service_name' => 'string', 'service_version' => 'string', 'environment' => 'string',
            'logging.level' => 'string', 'logging.channel' => 'string', 'logging.redaction' => 'bool', 'logging.stream' => 'string',
            'logging.application_logger' => 'bool',
            'tracing.enabled' => 'bool', 'tracing.sample_rate' => 'float', 'tracing.batch_size' => 'int',
            'tracing.max_attributes' => 'int', 'tracing.max_events' => 'int', 'tracing.otlp_endpoint' => 'string',
            'tracing.otlp_timeout_ms' => 'int', 'tracing.circuit_breaker' => 'bool',
            'tracing.cb_threshold' => 'int', 'tracing.cb_cooldown' => 'int', 'metrics.buckets' => 'array',
        ], $provider->schema());
    }
}
