<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics;

use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Core\Metrics\Metric\Counter;
use KaririCode\Observability\Core\Metrics\Metric\Gauge;
use KaririCode\Observability\Core\Metrics\Metric\Histogram;
use KaririCode\Observability\Exception\InvalidMetricNameException;
use KaririCode\Observability\Exception\NegativeIncrementException;

/**
 * Keeps the counters, gauges and histograms of one process in memory until
 * a scrape or an export reads them: one series for each name and label set,
 * with descriptors for the exposition, views that drop labels and optional
 * exemplars.
 *
 * Labels are sorted before a series is chosen, so the same labels in any
 * order are one series. summary() records into a histogram: there is no
 * quantile sketch.
 *
 * Preconditions: the default buckets are the Prometheus defaults, in
 * seconds; the package's instrumentation records `_duration_ms` in
 * milliseconds, so pass boundaries in milliseconds when those histograms
 * matter.
 *
 * Thread-safety: one registry per process; a recording call completes
 * before the next starts, and collect() returns clones.
 *
 * Side effects: recording creates or updates series in memory; reset()
 * clears them.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * $registry = new MetricRegistry(defaultBuckets: [25, 50, 100]);
 *
 * $registry->histogram('http_request_duration_ms', 37.0, ['route' => '/orders']);
 *
 * $series = 'http_request_duration_ms{route=/orders}';
 * $duration = $registry->collect()->histograms[$series];
 * assert($duration->buckets()['25'] === 0 && $duration->buckets()['50'] === 1);
 * ```
 *
 * References: ADR-010, ADR-016; OpenMetrics 1.0; SPEC-001 §6.
 *
 * @api
 */
final class MetricRegistry implements MetricCollector
{
    private const string NAME_PATTERN = '/^[a-zA-Z_:][a-zA-Z0-9_:.]*\z/';

    /** The series-key separator and escape bytes; label data remains unchanged. */
    private const array LABEL_KEY_ESCAPES = ['%' => '%25', ',' => '%2C', '=' => '%3D'];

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
            throw NegativeIncrementException::onCounter($name);
        }

        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->counters[$key])) {
            $this->counters[$key] = new Counter($name, self::asText($labels));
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
            $this->counters[$key] = new Counter($name, self::asText($labels));
        }

        $this->counters[$key]->add($value, $exemplar);
    }

    #[\Override]
    public function gauge(string $name, float $value, array $labels = []): void
    {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);
        $this->gauges[$key] = new Gauge(name: $name, value: $value, labels: self::asText($labels));
    }

    #[\Override]
    public function histogram(string $name, float $value, array $labels = []): void
    {
        $this->validateName($name);
        $labels = $this->applyViews($name, $labels);
        $key = $this->labelKey($name, $labels);

        if (!isset($this->histograms[$key])) {
            $this->histograms[$key] = new Histogram(name: $name, labels: self::asText($labels), boundaries: $this->defaultBuckets);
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
            $this->histograms[$key] = new Histogram(name: $name, labels: self::asText($labels), boundaries: $this->defaultBuckets);
        }

        $this->histograms[$key]->observe($value, $exemplar);
    }

    #[\Override]
    public function summary(string $name, float $value, array $labels = []): void
    {
        $this->histogram(name: $name, value: $value, labels: $labels);
    }

    /** Point-in-time copy (clones) of every series, keyed by series identity. */
    #[\Override]
    public function collect(): MetricSnapshot
    {
        return new MetricSnapshot(
            counters: array_map(static fn(Counter $counter): Counter => clone $counter, $this->counters),
            gauges: array_map(static fn(Gauge $gauge): Gauge => clone $gauge, $this->gauges),
            histograms: array_map(static fn(Histogram $histogram): Histogram => clone $histogram, $this->histograms),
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
            throw InvalidMetricNameException::malformed();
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

    /**
     * The labels a series keeps. A value that is not a string, against the documented type, would fail only when the
     * metrics are rendered, and the scrape would lose all of them: it is kept as the text its key has.
     *
     * @param array<string, scalar|\Stringable|null> $labels
     * @return array<string, string>
     */
    private static function asText(array $labels): array
    {
        $texts = [];

        foreach ($labels as $name => $value) {
            $texts[$name] = (string) $value;
        }

        return $texts;
    }

    /** @param array<string, string> $labels */
    private function labelKey(string $name, array $labels): string
    {
        if ($labels === []) {
            return $name;
        }

        // applyViews() has already sorted the label set. Keep the original
        // representation when exactly the expected delimiters occur.
        $parts = [];
        foreach ($labels as $k => $v) {
            $parts[] = "{$k}={$v}";
        }

        $joined = implode(',', $parts);
        $count = count($labels);
        if (substr_count($joined, '=') === $count && substr_count($joined, ',') === $count - 1) {
            return $name . '{' . $joined . '}';
        }

        // An escaped form with a distinct opening separator cannot collide
        // either with an ordinary key or with another escaped label set.
        return $this->escapedLabelKey($name, $labels);
    }

    /** @param array<array-key, string> $labels PHP may cast numeric label keys to integers. */
    private function escapedLabelKey(string $name, array $labels): string
    {
        $parts = [];
        foreach ($labels as $k => $v) {
            // Interpolated as in labelKey(): a value that is not a string, against
            // the documented type, gets a key in both forms or in neither.
            $parts[] = strtr("{$k}", self::LABEL_KEY_ESCAPES) . '=' . strtr("{$v}", self::LABEL_KEY_ESCAPES);
        }

        return $name . '[' . implode(',', $parts) . ']';
    }
}
