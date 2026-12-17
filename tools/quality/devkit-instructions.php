<?php

declare(strict_types=1);

/*
 * The workload behind the README's micro-benchmarks, for kcode perf:cachegrind
 * (Spec 4.6 §13.4): Devkit passes the number of passes in $argv[1] and counts
 * the instructions of one steady pass. A pass is 1,000 of each operation.
 */

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\TracerImpl;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$passes = (int) ($argv[1] ?? 1);
$tracer = new TracerImpl(exporter: new NullExporter(), options: new TracerOptions(batchSize: 512));
$registry = new MetricRegistry();
$logger = new StructuredLogger(LogLevel::Debug);
$logger->addHandler(new NullHandler());

for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < 1000; ++$i) {
        $tracer->startSpan('operation')->end();
        $registry->increment('http_requests_total', 1.0, ['method' => 'GET', 'status' => '200']);
        $logger->info('Order processed', ['order_id' => 42]);
    }
}
