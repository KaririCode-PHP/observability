<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\ValueObject\Resource;

/**
 * Settings of a TracerImpl: export batch size, sampler, span limits,
 * resource and ID source.
 *
 * A Parameter Object (Spec V4.3.3 §13). The tracer's collaborators — exporter,
 * context storage, clock — stay constructor arguments; what only shapes its
 * behaviour lives here.
 *
 * Preconditions: batchSize ≥ 1, else ConfigurationException 8208.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $options = new TracerOptions(sampler: new ParentBasedSampler(new TraceIdRatioSampler(0.1)));
 *     $tracer  = new TracerImpl($exporter, $options);
 *
 * References: ADR-016.
 *
 * @api
 */
final readonly class TracerOptions
{
    public function __construct(
        public int $batchSize = 256,
        public Sampler $sampler = new AlwaysOnSampler(),
        public SpanLimits $spanLimits = new SpanLimits(),
        public ?Resource $resource = null,
        public IdGenerator $ids = new IdGenerator(),
    ) {
        if ($batchSize < 1) {
            throw ConfigurationException::invalidSetting('tracer batch size');
        }
    }
}
