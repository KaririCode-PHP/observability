<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

/**
 * Source code of one generated decorator and the class name it declares,
 * as DecoratorSourceGenerator returns them and DecoratorFactory caches
 * them.
 *
 * Preconditions: the source declares exactly that class, in the global
 * namespace of the generated file.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `file_put_contents($path, $generated->source)`.
 *
 * References: ADR-008.
 *
 * @api
 */
final readonly class GeneratedDecorator
{
    public function __construct(
        public string $className,
        public string $source,
    ) {}
}
