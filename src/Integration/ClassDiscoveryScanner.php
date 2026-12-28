<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Observability\Attribute\Handler\MethodMetadata;
use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Observable;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Exception\DiscoveryUnavailableException;
use KaririCode\Observability\Exception\ServiceTargetMissingException;

/**
 * Finds classes whose methods carry observability attributes and registers
 * an instrumented proxy for each under an alias id.
 *
 * The proxy intercepts calls through __call and is NOT type-compatible with
 * the service — replacing the original container entry would break every
 * type-hinted consumer — so it is registered as
 * `observability.instrumented.{FQCN}` and requested explicitly (ADR-008).
 * Transparent instrumentation needs generated decorators (proposed).
 *
 * Directory scanning uses kariricode/class-discovery; scanClasses() and
 * registerClassesInContainer() need no dependency. A failing discovery or
 * container never breaks boot (ADR-007).
 *
 * Preconditions: scan() needs kariricode/class-discovery, or a class
 * finder closure; the scanned classes are autoloadable.
 *
 * Thread-safety: meant for boot time, once per process.
 *
 * Side effects: reads the given directories; binds alias ids in the
 * container.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Attribute\Traced;
 * use KaririCode\Observability\Integration\ClassDiscoveryScanner;
 *
 * final class ShippingService
 * {
 *     #[Traced]
 *     public function quote(): void {}
 *
 *     #[Metered]
 *     public function ship(): void {}
 * }
 *
 * $classFinder = static fn(string $attribute, array $directories) => [ShippingService::class];
 * $scanner = new ClassDiscoveryScanner(new ServiceInstrumentor(), $classFinder);
 *
 * $summary = $scanner->summary([__DIR__]);
 *
 * assert($summary['classes'] === 1 && $summary['methods'] === 2);
 * assert($summary['traced'] === 1 && $summary['metered'] === 1);
 * ```
 *
 * References: ADR-004, ADR-007, ADR-008.
 *
 * @api
 */
final class ClassDiscoveryScanner
{
    /** Container id prefix for instrumented proxies. */
    public const string PROXY_ID_PREFIX = 'observability.instrumented.';

    /** @var list<class-string> */
    private const array OBSERVABILITY_ATTRIBUTES = [
        Traced::class,
        Metered::class,
        Logged::class,
        Observable::class,
    ];

    /**
     * @param ?\Closure(class-string, list<string>): mixed $classFinder
     *        classes carrying an attribute under the directories — for example
     *        kariricode/class-discovery's `$discovery->discover(...)`
     */
    public function __construct(
        private readonly ServiceInstrumentor $instrumentor,
        private readonly ?\Closure $classFinder = null,
    ) {}

    public static function proxyId(string $className): string
    {
        return self::PROXY_ID_PREFIX . $className;
    }

    /**
     * @param list<string> $directories
     * @return array<class-string, array<string, MethodMetadata>> class → annotated methods
     *
     * @throws DiscoveryUnavailableException without a class finder
     */
    public function scan(array $directories): array
    {
        $discover = $this->classFinder ?? throw DiscoveryUnavailableException::classFinderMissing();

        $discovered = [];

        foreach (self::OBSERVABILITY_ATTRIBUTES as $attributeClass) {
            try {
                $classes = $discover($attributeClass, $directories);
            } catch (\Throwable) {
                continue; // One failing attribute scan does not stop the others
            }

            if (is_iterable($classes)) {
                $discovered = $this->collect($classes, $discovered);
            }
        }

        return $discovered;
    }

    /**
     * @param iterable<mixed> $classes
     * @param array<class-string, array<string, MethodMetadata>> $discovered
     * @return array<class-string, array<string, MethodMetadata>>
     */
    private function collect(iterable $classes, array $discovered): array
    {
        foreach ($classes as $className) {
            if (!is_string($className) || !class_exists($className) || isset($discovered[$className])) {
                continue;
            }

            $methods = $this->instrumentor->scan($className);
            if ($methods !== []) {
                $discovered[$className] = $methods;
            }
        }

        return $discovered;
    }

    /**
     * @param list<class-string> $classes
     * @return array<class-string, array<string, MethodMetadata>>
     */
    public function scanClasses(array $classes): array
    {
        $result = [];

        foreach ($classes as $className) {
            $methods = $this->instrumentor->scan($className);

            if ($methods !== []) {
                $result[$className] = $methods;
            }
        }

        return $result;
    }

    /**
     * @param list<string> $directories
     * @return int Number of proxies registered
     */
    public function registerInContainer(BindableContainer $container, array $directories): int
    {
        return $this->register($container, $this->scan($directories));
    }

    /**
     * @param list<class-string> $classes
     * @return int Number of proxies registered
     */
    public function registerClassesInContainer(BindableContainer $container, array $classes): int
    {
        return $this->register($container, $this->scanClasses($classes));
    }

    /**
     * @param list<string> $directories
     * @return array{classes: int, methods: int, traced: int, metered: int, logged: int}
     */
    public function summary(array $directories): array
    {
        $summary = ['classes' => 0, 'methods' => 0, 'traced' => 0, 'metered' => 0, 'logged' => 0];

        foreach ($this->scan($directories) as $methods) {
            $summary['classes']++;
            $summary['methods'] += count($methods);

            foreach ($methods as $metadata) {
                $summary['traced'] += (int) $metadata->isTraced();
                $summary['metered'] += (int) $metadata->isMetered();
                $summary['logged'] += (int) $metadata->isLogged();
            }
        }

        return $summary;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @param array<class-string, array<string, MethodMetadata>> $discovered */
    private function register(BindableContainer $container, array $discovered): int
    {
        $instrumentor = $this->instrumentor;

        foreach (array_keys($discovered) as $className) {
            $container->bind(abstract: self::proxyId($className), concrete: static function () use ($container, $instrumentor, $className): object {
                $service = $container->get($className);
                if (!is_object($service)) {
                    throw ServiceTargetMissingException::noObjectFor($className);
                }

                return $instrumentor->createProxy($service);
            }, singleton: true);
        }

        return count($discovered);
    }
}
