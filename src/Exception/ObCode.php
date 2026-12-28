<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/observability: block 8200–8249 of the
 * ecosystem registry under the prefix OB, so a log line that starts with
 * `[OB_8203]` names this package and one failure. The layout follows the
 * failure kinds:
 *
 *     8200–8202  trace context ...... Validation
 *     8203–8208  configuration ...... Configuration
 *     8209       context slots ...... Runtime
 *     8210–8214  export ............. Runtime
 *     8215       configuration ...... Configuration
 *     8216–8219  security events .... Validation
 *     8220–8229  metrics ............ Validation
 *     8230–8239  log handlers ....... Runtime
 *     8240–8249  container .......... ContainerFailure
 *
 * Each code has its own final class, named after the case and suffixed
 * Exception (ObCode::InvalidSetting is InvalidSettingException); 8209,
 * 8216 and 8230 are ContextSlotException, InvalidSecurityEventException
 * and LogHandlerException (ADR-024).
 *
 * 8202, 8211–8213, 8222 and 8240 are retired and never reused; a case is
 * never renumbered (registry rule 4).
 *
 * The one backed enum in the package: kariricode/exception's ErrorCode
 * extends \BackedEnum, so the codes can travel as integers (ADR-021).
 *
 * Preconditions: a new failure takes the next free number of its kind's
 * range; CodeBlockRegistryTest checks the block against CODE-BLOCKS.md.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
 * use KaririCode\Observability\Exception\InvalidSamplingRatioException;
 * use KaririCode\Observability\Exception\ObCode;
 *
 * try {
 *     new TraceIdRatioSampler(1.5);
 * } catch (InvalidSamplingRatioException $refused) {
 *     assert($refused->errorCode === ObCode::InvalidSamplingRatio);
 *     assert(str_starts_with($refused->getMessage(), '[OB_8203]'));
 * }
 * assert(isset($refused) && ObCode::prefix() === 'OB');
 * ```
 *
 * References: Spec V4.3.3 §8.4; kariricode/exception ErrorCode and
 * CODE-BLOCKS.md; ADR-021.
 *
 * @api
 */
enum ObCode: int implements ErrorCode
{
    case InvalidTraceId = 8200;
    case InvalidSpanId = 8201;
    case InvalidSamplingRatio = 8203;
    case DiscoveryUnavailable = 8204;
    case DecoratorUnsupported = 8205;
    case DecoratorCacheUnwritable = 8206;
    case ProviderNotRegistered = 8207;
    case InvalidSetting = 8208;
    case ContextSlotTypeMismatch = 8209;
    case ExportFailed = 8210;
    case ExportStreamUnavailable = 8214;
    case RedactionRequired = 8215;
    case InvalidSecurityEventType = 8216;
    case InvalidMetricName = 8220;
    case NegativeIncrement = 8221;
    case LogHandlerFailed = 8230;
    case ServiceTargetMissing = 8241;
    case UnexpectedServiceType = 8242;

    #[\Override]
    public static function prefix(): string
    {
        return 'OB';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(8200, 8249);
    }
}
