<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * The role of a span in a trace, as OpenTelemetry defines it: Server and
 * Client for the two ends of a synchronous call, Producer and Consumer for
 * the two ends of a message, Internal for work inside one process.
 *
 * Trace views use it to pair the spans of a call, and OTLP encodes it as
 * SPAN_KIND_*.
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
 * use KaririCode\Observability\Core\Tracing\Tracer;
 * use KaririCode\Observability\Enum\SpanKind;
 *
 * $span = (new Tracer())->startSpan('GET /orders', SpanKind::Server);
 *
 * assert($span->kind === SpanKind::Server);
 * $span->end();
 * ```
 *
 * References: OpenTelemetry trace API, SpanKind; OTLP trace proto.
 *
 * @api
 */
enum SpanKind
{
    /** Outbound call to a remote service. */
    case Client;

    /** Inbound request from a remote client. */
    case Server;

    /** Local operation that does not cross process boundaries. */
    case Internal;

    /** Message producer (async messaging). */
    case Producer;

    /** Message consumer (async messaging). */
    case Consumer;
}
