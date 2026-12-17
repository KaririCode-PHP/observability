<?php

declare(strict_types=1);

/*
 * The workload of the lane observability, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application traces, counts and logs
 * the requests it serves, the operations of the README's micro-benchmarks.
 * Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass is 1,000 of each operation: a span
 * started and ended, a counter incremented, an entry logged to a handler
 * that drops it, so the lane counts the library's own work and no I/O. It
 * reads every span and the counter (E-094), and a run whose counts differ
 * from the expected ones fails (ADR-022).
 */

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\TracerImpl;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// library, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_OPERATIONS = 1_000;

$passes = (int) ($argv[1] ?? 1);
$tracer = new TracerImpl(exporter: new NullExporter(), options: new TracerOptions(batchSize: 512));
$registry = new MetricRegistry();
$logger = new StructuredLogger(LogLevel::Debug);
$logger->addHandler(new NullHandler());

$recorded = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_OPERATIONS; ++$i) {
        $span = $tracer->startSpan('operation');
        $recorded += $span->isRecording() ? 1 : 0;
        $span->end();
        $registry->increment('http_requests_total', 1.0, ['method' => 'GET', 'status' => '200']);
        $logger->info('Order processed', ['order_id' => 42]);
    }
}

$counted = 0;
foreach ($registry->collect()->counters as $counter) {
    $counted += (int) $counter->value();
}

if ($recorded !== $passes * LANE_OPERATIONS || $counted !== $passes * LANE_OPERATIONS) {
    fwrite(STDERR, sprintf("The lane recorded %d spans and counted %d requests of %d.\n", $recorded, $counted, $passes * LANE_OPERATIONS));
    exit(1);
}
