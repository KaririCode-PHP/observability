<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Root of every exception this package throws: catch it to handle any
 * observability failure in one place.
 *
 * Each concrete subclass is final and implements exactly one family of
 * kariricode/contract 2.11 (Validation, Configuration, ContainerFailure or
 * Runtime), so the edge maps it to a response without knowing this
 * package. Messages state what failed and what to do next, never the
 * rejected value (Spec V4.3.3 E-047).
 *
 * Codes come from the registry block 8200–8249: 8200–8201 trace context,
 * 8203–8207 configuration, 8210 and 8214 export, 8220–8221 metrics, 8230
 * log handlers, 8241–8242 container. 8202, 8211–8213, 8222 and 8240 are
 * retired and never reused.
 *
 * Example:
 *
 *     try {
 *         $provider->boot();
 *     } catch (ObservabilityException $failure) {
 *         $logger->warning('Observability wiring failed', ['code' => $failure->getCode()]);
 *     }
 *
 * References: ADR-012, SPEC-001 §13.
 */
abstract class ObservabilityException extends \RuntimeException implements ExceptionInterface {}
