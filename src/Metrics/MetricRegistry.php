<?php

declare(strict_types=1);

namespace KaririCode\Observability\Metrics;

use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Exception\InvalidMetricException;
use KaririCode\Observability\Metrics\Metric\Counter;
use KaririCode\Observability\Metrics\Metric\Gauge;
use KaririCode\Observability\Metrics\Metric\Histogram;

/**
 * In-memory metric registry with metric views and descriptor support.
 *
 * Supports pre-registration via MetricDescriptor (HELP/TYPE in Prometheus),
 * label cardinality reduction via MetricView, and optional exemplar attachment.
 */
final class MetricRegistry implements MetricCollector
{
    private const string NAME_PATTERN = '/^[a-zA-Z_:][a-zA-Z0-9_:.]*$/';

    /** @var array<string, Counter> */
    private array $counters = [];

    /** @var array<string, Gauge> */
    private array $gauges = [];

    /** @var array<string, Histogram> */
    private array $histograms = [];

    /** @var array<string, MetricDescriptor> */
    private array $descriptors = [];

    /** @var list<MetricView> */
    private array $views = [];

    /** @param list<float> $defaultBuckets */
    public function __construct(
        private readonly array $defaultBuckets = [
            0.005, 0.01, 0.025, 0.05, 0.075, 0.1, 0.25, 0.5,
            0.75, 1.0, 2.5, 5.0, 7.5, 10.0,
        ],
    ) {}

    public function describe(MetricDescriptor $descriptor): void
    {
        $this->descriptors[$descriptor->name] = $descriptor;
    }

    public function addView(MetricView $view): void
    {
        $this->views[] = $view;
    }

    #[\Override]
    public function increment(string $name, float $value = 1.0, array $labels = []): void
    {
        $this->validateName($name);

        if ($value < 0) {
            throw InvalidMetricException::negativeIncrement($name);
        }

        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->counters[$key])) {
            $this->counters[$key] = new Counter($name, $labels);
        }

        $this->counters[$key]->add($value);
    }

    /**
     * Increment with an exemplar for trace-to-metric correlation.
     *
     * @param array<string, string> $labels
     */
    public function incrementWithExemplar(
        string $name,
        float $value,
        array $labels,
        Exemplar $exemplar,
    ): void {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->counters[$key])) {
            $this->counters[$key] = new Counter($name, $labels);
        }

        $this->counters[$key]->add($value, $exemplar);
    }

    #[\Override]
    public function gauge(string $name, float $value, array $labels = []): void
    {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);
        $this->gauges[$key] = new Gauge($name, $value, $labels);
    }

    #[\Override]
    public function histogram(string $name, float $value, array $labels = []): void
    {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->histograms[$key])) {
            $this->histograms[$key] = new Histogram($name, $labels, $this->defaultBuckets);
        }

        $this->histograms[$key]->observe($value);
    }

    /**
     * @param array<string, string> $labels
     */
    public function histogramWithExemplar(
        string $name,
        float $value,
        array $labels,
        Exemplar $exemplar,
    ): void {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->histograms[$key])) {
            $this->histograms[$key] = new Histogram($name, $labels, $this->defaultBuckets);
        }

        $this->histograms[$key]->observe($value, $exemplar);
    }

    #[\Override]
    public function summary(string $name, float $value, array $labels = []): void
    {
        $this->histogram($name, $value, $labels);
    }

    /** Point-in-time copy (clones) of every series, keyed by series identity. */
    #[\Override]
    public function collect(): MetricSnapshot
    {
        return new MetricSnapshot(
            array_map(static fn(Counter $counter): Counter => clone $counter, $this->counters),
            array_map(static fn(Gauge $gauge): Gauge => clone $gauge, $this->gauges),
            array_map(static fn(Histogram $histogram): Histogram => clone $histogram, $this->histograms),
        );
    }

    /** @return array<string, MetricDescriptor> */
    public function descriptors(): array
    {
        return $this->descriptors;
    }

    #[\Override]
    public function reset(): void
    {
        $this->counters = [];
        $this->gauges = [];
        $this->histograms = [];
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function validateName(string $name): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw InvalidMetricException::invalidName();
        }
    }

    /**
     * @param array<string, string> $labels
     * @return array<string, string>
     */
    private function applyViews(string $name, array $labels): array
    {
        foreach ($this->views as $view) {
            if ($view->matches($name)) {
                $labels = $view->filterLabels($labels);
            }
        }

        // Canonical order: {b=1,a=2} and {a=2,b=1} are the same series and
        // expose identically, whatever order the call site used.
        ksort($labels);

        return $labels;
    }

    /** @param array<string, string> $labels */
    private function labelKey(string $name, array $labels): string
    {
        if ($labels === []) {
            return $name;
        }

        ksort($labels);
        $parts = [];
        foreach ($labels as $k => $v) {
            $parts[] = "{$k}={$v}";
        }

        return $name . '{' . implode(',', $parts) . '}';
    }
}
