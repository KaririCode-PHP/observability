<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Exception\DecoratorCacheUnwritableException;
use KaririCode\Observability\Exception\DecoratorUnsupportedException;

/**
 * Builds type-safe instrumentation decorators for interface-typed services.
 *
 * Generated classes are written once to a cache directory (temp file +
 * rename) and loaded with require_once — never eval(). File names are
 * content-addressed, so an existing file is always current. warmUp()
 * generates them ahead of time: a deploy step, or the DependencyInjection
 * compiler. The directory holds executable PHP: keep it out of the web
 * root and writable only by the deploy/runtime user — never a shared temp
 * directory.
 *
 * Preconditions: the service implements the interface
 * (DecoratorUnsupportedException otherwise); a service without annotated
 * methods is returned as it is.
 *
 * Thread-safety: concurrent processes may write the same file; the rename
 * is atomic, and identical content makes the last writer harmless.
 *
 * Side effects: creates the cache directory and writes generated PHP files
 * into it; loads them with require_once.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\DecoratorFactory;
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * interface Checkout { public function total(int $cents): int; }
 * final class CartCheckout implements Checkout
 * {
 *     #[Metered(metricName: 'checkout')]
 *     public function total(int $cents): int { return $cents; }
 * }
 *
 * $metrics = new MetricRegistry();
 * $cache = sys_get_temp_dir() . '/decorators-' . getmypid();
 * $factory = new DecoratorFactory(new ServiceInstrumentor(metrics: $metrics), $cache);
 *
 * $checkout = $factory->decorate(new CartCheckout(), Checkout::class);
 * assert($checkout instanceof Checkout && $checkout->total(990) === 990);
 * assert($metrics->collect()->counters['checkout_total']->value() === 1.0);
 *
 * array_map(unlink(...), glob($cache . '/*') ?: []);
 * rmdir($cache);
 * ```
 *
 * References: ADR-004, ADR-008.
 *
 * @api
 */
final class DecoratorFactory
{
    public function __construct(
        private readonly ServiceInstrumentor $instrumentor,
        private readonly string $cacheDirectory,
        private readonly DecoratorSourceGenerator $generator = new DecoratorSourceGenerator(),
    ) {}

    /**
     * Wraps $service in a generated class implementing $interface; returns
     * $service unchanged when none of its methods is annotated.
     *
     * @template T of object
     * @param class-string<T> $interface
     * @return T
     *
     * @throws DecoratorUnsupportedException when a signature cannot be decorated
     * @throws DecoratorCacheUnwritableException when the cache directory is not writable
     */
    public function decorate(object $service, string $interface): object
    {
        if (!$service instanceof $interface) {
            throw DecoratorUnsupportedException::implementationNotOfInterface(interface: $interface, implementation: $service::class);
        }

        $instrumented = $this->instrumentor->wrapAll($service);
        if ($instrumented === []) {
            return $service;
        }

        $class = $this->load($interface, $service::class);
        /** @psalm-suppress MixedMethodCall the class is generated at runtime by DecoratorSourceGenerator; Psalm cannot type the constructor of a class known only at runtime (E-077) */
        $decorator = new $class($service, $instrumented);

        if (!$decorator instanceof $interface) {
            throw DecoratorUnsupportedException::decoratorNotOfInterface(interface: $interface, implementation: $service::class, decorator: $class);
        }

        return $decorator;
    }

    /**
     * Generates (if needed) and loads the decorator class.
     *
     * @param class-string $interface
     * @param class-string $implementation
     * @return class-string
     */
    public function load(string $interface, string $implementation): string
    {
        $generated = $this->generate($interface, $implementation);

        if (!class_exists($generated->className, false)) {
            /** @psalm-suppress UnresolvableInclude generated file: its path is known only at runtime, and Psalm resolves only the paths it can read before running (E-077) */
            require_once $this->write($generated);
        }

        if (!class_exists($generated->className, false)) {
            throw DecoratorUnsupportedException::generatedClassMissing(interface: $interface, implementation: $implementation, className: $generated->className);
        }

        return $generated->className;
    }

    /**
     * Writes every decorator ahead of time; classes without annotated
     * methods are skipped.
     *
     * @param array<class-string, class-string> $bindings interface → implementation
     * @return list<string> the generated files
     */
    public function warmUp(array $bindings): array
    {
        $files = [];

        foreach ($bindings as $interface => $implementation) {
            if ($this->instrumentor->scan($implementation) !== []) {
                $files[] = $this->write($this->generate($interface, $implementation));
            }
        }

        return $files;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * @param class-string $interface
     * @param class-string $implementation
     */
    private function generate(string $interface, string $implementation): GeneratedDecorator
    {
        return $this->generator->generate(interface: $interface, implementation: $implementation, instrumented: array_keys($this->instrumentor->scan($implementation)));
    }

    private function write(GeneratedDecorator $generated): string
    {
        $directory = rtrim($this->cacheDirectory, '/');
        $file = $directory . '/' . str_replace(search: '\\', replace: '_', subject: $generated->className) . '.php';

        if (is_file($file)) {
            return $file;
        }

        if (!is_dir($directory) && !@mkdir(directory: $directory, permissions: 0o755, recursive: true) && !is_dir($directory)) {
            throw DecoratorCacheUnwritableException::notAWritableDirectory();
        }

        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temporary, $generated->source) === false || !@rename($temporary, $file)) {
            @unlink($temporary);

            throw DecoratorCacheUnwritableException::notAWritableDirectory();
        }

        return $file;
    }
}
