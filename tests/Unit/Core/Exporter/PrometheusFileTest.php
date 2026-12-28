<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Exporter;

use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\Metrics\Metric\Gauge;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The file for the textfile collector of node_exporter, and the values that are no ordinary number. */
final class PrometheusFileTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kc-prometheus-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->files() as $file) {
            unlink($this->directory . '/' . $file);
        }
        rmdir($this->directory);
    }

    #[Test]
    public function eachExportReplacesTheWholeFileAndLeavesNoTemporaryOne(): void
    {
        $registry = new MetricRegistry();
        $path = $this->directory . '/app.prom';
        $exporter = new PrometheusExporter($registry, $path);

        $registry->gauge('jobs', 1.0);
        self::assertTrue($exporter->flush());
        self::assertSame($exporter->render(), file_get_contents($path));

        $registry->gauge('jobs', 2.0);
        $exporter->shutdown();

        self::assertStringContainsString("jobs 2\n", (string) file_get_contents($path));
        self::assertSame(['app.prom'], $this->files());
    }

    #[Test]
    public function aFileThatCannotBeWrittenIsReported(): void
    {
        $exporter = new PrometheusExporter(new MetricRegistry(), $this->directory . '/missing/app.prom');

        self::assertFalse($exporter->export([]));
        self::assertSame([], $this->files());
    }

    #[Test]
    public function withoutAPathThereIsNothingToWrite(): void
    {
        self::assertTrue(new PrometheusExporter(new MetricRegistry())->export([]));
        self::assertSame([], $this->files());
    }

    #[Test]
    public function valuesThatAreNotFiniteHaveTheirPrometheusNames(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('ratio', NAN);
        $registry->gauge('upper', INF);
        $registry->gauge('lower', -INF);

        $output = new PrometheusExporter($registry)->render();

        self::assertStringContainsString("\nratio NaN\n", $output);
        self::assertStringContainsString("\nupper +Inf\n", $output);
        self::assertStringContainsString("\nlower -Inf\n", $output);
    }

    #[Test]
    public function aGaugeGoesUpAndDown(): void
    {
        $gauge = new Gauge('workers', 3.0);

        $gauge->increment();
        $gauge->decrement(2.5);
        self::assertSame(1.5, $gauge->value());

        $gauge->set(7.0);
        self::assertSame(7.0, $gauge->value());
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_values(array_diff(scandir($this->directory) ?: [], ['.', '..']));
    }
}
