<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Span outcome, mirroring OpenTelemetry's StatusCode.
 *
 * Semantics follow the OpenTelemetry Trace API ("Set Status"): Unset is
 * the default and setting it is a no-op; Ok is final once set; only Error
 * carries a description. Instrumentation leaves successful spans Unset —
 * deciding that a span is Ok belongs to application code.
 *
 * Pure enum: the OTLP wire codes (0/1/2) live in the exporter, not in the
 * domain (Spec V4.3.3 E-003, ARFA 1.3 P4).
 */
enum SpanStatus
{
    case Unset;
    case Ok;
    case Error;
}
