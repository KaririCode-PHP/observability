<?php

declare(strict_types=1);

/**
 * Micro-benchmarks behind the performance figures in SPEC-001 §15.
 *
 * Usage: php benchmarks/run.php [iterations]
 * Autoloader: vendor/autoload.php, or the path in KARIRICODE_AUTOLOAD.
 * Figures depend on the host, PHP build and opcache/JIT settings: compare
 * runs on the same machine only. Each figure is the median of five runs.
 */

use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Attribute\InstrumentedCallable;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
use KaririCode\Observability\Core\Telemetry;
use KaririCode\Observability\Core\Tracing\TracerImpl;
use KaririCode\Observability\Enum\LogLevel;

$autoload = getenv('KARIRICODE_AUTOLOAD');
require is_string($autoload) && $autoload !== '' ? $autoload : __DIR__ . '/../vendor/autoload.php';

$iterations = max(1_000, (int) ($argv[1] ?? 100_000));

/** @param \Closure(): mixed $operation */
$nanosecondsPerOperation = static function (\Closure $operation) use ($iterations): float {
    for ($i = 0; $i < 1_000; $i++) {
        $operation();
    }

    $samples = [];
    for ($run = 0; $run < 5; $run++) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) {
            $operation();
        }
        $samples[] = (float) (hrtime(true) - $start) / $iterations;
    }
    sort($samples);

    return $samples[2];
};

$sampled = new TracerImpl(exporter: new NullExporter(), options: new TracerOptions(batchSize: 512));
$dropped = new TracerImpl(exporter: new NullExporter(), options: new TracerOptions(sampler: new AlwaysOffSampler()));
$registry = new MetricRegistry();
$plainLogger = new StructuredLogger(LogLevel::Debug);
$plainLogger->addHandler(new NullHandler());
$fullLogger = new StructuredLogger(LogLevel::Debug);
$fullLogger->addProcessor(new ContextEnrichmentProcessor());
$fullLogger->addProcessor(new RedactionProcessor());
$fullLogger->addHandler(new NullHandler());
$work = static fn(int $value): int => $value + 1;
$instrumented = new InstrumentedCallable(
    $work,
    new MethodMetadata('Bench', 'work', new Traced(spanName: 'bench.work'), new Metered(metricName: 'bench_work'), null, 'bench.work'),
    new Telemetry($sampled, $registry),
);

$cases = [
    'span start + end (sampled)'               => static function () use ($sampled): void {
        $sampled->startSpan('operation')->end();
    },
    'span start + end (dropped by sampler)'    => static function () use ($dropped): void {
        $dropped->startSpan('operation')->end();
    },
    'span with 5 attributes'                   => static function () use ($sampled): void {
        $span = $sampled->startSpan('operation');
        $span->setAttribute('http.method', 'GET')->setAttribute('http.route', '/orders/{id}')
            ->setAttribute('http.status_code', 200)->setAttribute('user.tier', 'gold')->setAttribute('retry', false);
        $span->end();
    },
    'counter increment (2 labels)'             => static function () use ($registry): void {
        $registry->increment('http_requests_total', 1.0, ['method' => 'GET', 'status' => '200']);
    },
    'histogram observe (2 labels)'             => static function () use ($registry): void {
        $registry->histogram('http_duration_ms', 12.5, ['method' => 'GET', 'status' => '200']);
    },
    'log, no processors'                       => static function () use ($plainLogger): void {
        $plainLogger->info('Order processed', ['order_id' => 42]);
    },
    'log, enrichment + redaction'              => static function () use ($fullLogger): void {
        $fullLogger->info('Order processed for bob@example.org', ['order_id' => 42]);
    },
    // Both calls return their result, so neither is a call whose value is dropped.
    'direct call (baseline)'                   => static fn(): int => $work(1),
    'instrumented call (span + 2 metrics)'     => static fn(): mixed => $instrumented(1),
];

printf(
    "PHP %s | opcache %s | JIT %s | %d iterations × 5 runs (median)\n\n",
    PHP_VERSION,
    function_exists('opcache_get_status') ? 'loaded' : 'not loaded',
    (string) ini_get('opcache.jit') !== '' && function_exists('opcache_get_status') ? (string) ini_get('opcache.jit') : 'off',
    $iterations
);
printf("| %-40s | %10s |\n|%s|%s|\n", 'Operation', 'µs/op', str_repeat('-', 42), str_repeat('-', 12));
foreach ($cases as $label => $operation) {
    printf("| %-40s | %10.2f |\n", $label, $nanosecondsPerOperation($operation) / 1_000);
}
