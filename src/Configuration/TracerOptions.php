<?php

declare(strict_types=1);

namespace KaririCode\Observability\Configuration;

use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Tracing\IdGenerator;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\ValueObject\Resource;

/**
 * Settings of a Tracer: export batch size, sampler, span limits,
 * resource and ID source.
 *
 * A Parameter Object (Spec V4.3.3 §13). The tracer's collaborators — exporter,
 * context storage, clock — stay constructor arguments; what only shapes its
 * behaviour lives here.
 *
 * Preconditions: batchSize ≥ 1, else InvalidSettingException.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Configuration\TracerOptions;
 * use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
 * use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $options = new TracerOptions(sampler: new ParentBasedSampler(new TraceIdRatioSampler(0.0)));
 * $tracer = new Tracer(options: $options);
 *
 * $span = $tracer->startSpan('GET /health');
 *
 * assert(!$span->isRecording() && !$span->spanContext->isSampled());
 * ```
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
            throw InvalidSettingException::outOfRange('tracer batch size');
        }
    }
}
