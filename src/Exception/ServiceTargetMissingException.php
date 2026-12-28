<?php

declare(strict_types=1);

namespace KaririCode\Observability\Exception;

use KaririCode\Exception\ContainerException;

/**
 * The container returned no object for a service registered for
 * instrumentation.
 *
 * Family ContainerFailure; code 8241 (ObCode::ServiceTargetMissing).
 *
 * Preconditions: noObjectFor() takes the service's class name.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Traced;
 * use KaririCode\Observability\Exception\ServiceTargetMissingException;
 * use KaririCode\Observability\Integration\ClassDiscoveryScanner;
 *
 * final class Exports
 * {
 *     #[Traced]
 *     public function run(): void {}
 * }
 * $container = new class implements BindableContainer {
 *     private array $bindings = [];
 *     public function get(string $id): mixed { return ($this->bindings[$id] ?? fn() => null)(); }
 *     public function has(string $id): bool { return isset($this->bindings[$id]); }
 *     public function bind(string $abstract, $concrete, bool $singleton = false): void
 *     {
 *         $this->bindings[$abstract] = $concrete;
 *     }
 *     public function instance(string $abstract, mixed $value): void {}
 * };
 * $scanner = new ClassDiscoveryScanner(new ServiceInstrumentor());
 * $scanner->registerClassesInContainer($container, [Exports::class]);
 *
 * try {
 *     $container->get(ClassDiscoveryScanner::proxyId(Exports::class));
 * } catch (ServiceTargetMissingException $refused) {
 *     assert($refused->serviceId === Exports::class);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008, ADR-021, ADR-024; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class ServiceTargetMissingException extends ContainerException
{
    /** The instrumented service the container returned no object for. */
    public private(set) string $serviceId = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ObCode::ServiceTargetMissing, message: $message);
    }

    public static function noObjectFor(string $className): self
    {
        $missing = new self('The container returned no object for instrumented service ' . self::quote($className) . '.');
        $missing->serviceId = $className;

        return $missing;
    }
}
