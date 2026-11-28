<?php

declare(strict_types=1);

namespace KaririCode\Observability\Enum;

/**
 * Span role within a trace, aligned with OpenTelemetry SpanKind.
 *
 * Determines how the span is rendered in trace visualizers and
 * affects sampling decisions in adaptive sampling strategies.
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
