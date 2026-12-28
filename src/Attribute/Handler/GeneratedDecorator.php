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
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\GeneratedDecorator;
 *
 * $generated = new GeneratedDecorator('App\Generated\MailerDecorator', "<?php\n// ...\n");
 *
 * $file = tempnam(sys_get_temp_dir(), 'decorator');
 * assert($file !== false);
 * file_put_contents($file, $generated->source);
 *
 * assert(file_get_contents($file) === $generated->source);
 * unlink($file);
 * ```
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
