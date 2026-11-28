<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Container;

use KaririCode\Contract\DI\BindableContainer;

/**
 * Minimal BindableContainer (kariricode/contract 2.11) for provider and
 * scanner tests: factories, singletons and instances, nothing else.
 */
final class ArrayContainer implements BindableContainer
{
    /** @var array<string, \Closure(): mixed> */
    private array $factories = [];

    /** @var array<string, bool> */
    private array $singletons = [];

    /** @var array<string, mixed> */
    private array $resolved = [];

    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $concrete ??= $abstract;
        $this->factories[$abstract] = is_string($concrete)
            ? static fn(): mixed => new $concrete()
            : \Closure::fromCallable($concrete);
        $this->singletons[$abstract] = $singleton;
        unset($this->resolved[$abstract]);
    }

    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->resolved[$abstract] = $value;
    }

    #[\Override]
    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->resolved);
    }

    #[\Override]
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->resolved)) {
            return $this->resolved[$id];
        }

        $factory = $this->factories[$id] ?? throw new \OutOfBoundsException("Unknown service {$id}");
        $service = $factory();

        if ($this->singletons[$id] ?? false) {
            $this->resolved[$id] = $service;
        }

        return $service;
    }
}
