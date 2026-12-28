<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * The decorator cache directory is missing or not writable.
 *
 * Generated decorators are loaded from that directory, so only the
 * deploy or runtime user may write it.
 * Family Configuration; code 8206 (ObCode::DecoratorCacheUnwritable).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Exception\DecoratorCacheUnwritableException;
 * use KaririCode\Observability\Exception\ObCode;
 * use KaririCode\Observability\Provider\ObservabilityServiceProvider;
 *
 * try {
 *     (new ObservabilityServiceProvider())->decoratorFactory();   // no instrumentation.cache_dir
 * } catch (DecoratorCacheUnwritableException $refused) {
 *     assert($refused->errorCode === ObCode::DecoratorCacheUnwritable);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class DecoratorCacheUnwritableException extends ConfigurationFailure
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::DecoratorCacheUnwritable, message: $message);
    }

    public static function notAWritableDirectory(): self
    {
        return new self(
            'The decorator cache directory is missing or not writable: set instrumentation.cache_dir '
            . 'to a directory only the deploy/runtime user can write.',
        );
    }
}
