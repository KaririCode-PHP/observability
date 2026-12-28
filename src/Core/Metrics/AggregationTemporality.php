<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Metrics;

/**
 * Whether metric points are running totals or the change since the last
 * collection.
 *
 * Cumulative: each point is the running total (the Prometheus model).
 * Delta: each point is the change since the last report (the StatsD
 * model). MetricView declares a temporality, but no exporter applies
 * Delta yet: every exporter reports cumulative totals.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\MetricView;
 * use KaririCode\Observability\Core\Metrics\AggregationTemporality;
 *
 * $view = new MetricView('jobs.*', temporality: AggregationTemporality::Delta);
 *
 * assert($view->temporality === AggregationTemporality::Delta);
 * assert((new MetricView('jobs.*'))->temporality === AggregationTemporality::Cumulative);
 * ```
 *
 * References: OpenTelemetry metrics data model, temporality.
 *
 * @api
 */
enum AggregationTemporality
{
    case Cumulative;
    case Delta;
}
