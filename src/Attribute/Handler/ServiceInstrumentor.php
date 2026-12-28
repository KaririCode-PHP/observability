<?php

declare(strict_types=1);

namespace KaririCode\Observability\Attribute\Handler;

use KaririCode\Observability\Attribute\InstrumentedCallable;
use KaririCode\Observability\Attribute\Logged;
use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Observable;
use KaririCode\Observability\Attribute\Traced;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Core\Telemetry;

/**
 * Reads #[Traced], #[Metered], #[Logged] and #[Observable] from public
 * instance methods and builds {@see InstrumentedCallable} wrappers.
 *
 * Reflection runs in scan() — once per class, typically at boot. Static,
 * abstract and constructor methods are skipped: an instance-bound wrapper
 * cannot call them.
 *
 * Preconditions: the scanned class is autoloadable; a method without any
 * of the attributes gets no wrapper (wrapMethod() returns null).
 *
 * Thread-safety: holds only its Telemetry; scan() reflects on every call,
 * so wrap services at boot and keep the wrappers.
 *
 * Side effects: reflection on the scanned classes; the wrappers record
 * telemetry when called.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
 * use KaririCode\Observability\Attribute\Metered;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 *
 * final class Billing
 * {
 *     #[Metered(metricName: 'invoice')]
 *     public function invoice(string $orderId): string { return "INV-{$orderId}"; }
 * }
 *
 * $metrics = new MetricRegistry();
 * $instrumentor = new ServiceInstrumentor(metrics: $metrics);
 * $invoice = $instrumentor->wrapMethod(new Billing(), 'invoice');
 *
 * assert($invoice !== null && $invoice('42') === 'INV-42');
 * assert($metrics->collect()->counters['invoice_total']->value() === 1.0);
 * ```
 *
 * References: ADR-004, ADR-008.
 *
 * @api
 */
final class ServiceInstrumentor
{
    private readonly Telemetry $telemetry;

    public function __construct(
        ?Tracer $tracer = null,
        ?MetricCollector $metrics = null,
        ?Logger $logger = null,
        Clock $clock = new SystemClock(),
    ) {
        $this->telemetry = new Telemetry(tracer: $tracer, metrics: $metrics, logger: $logger, clock: $clock);
    }

    /**
     * @param class-string $className
     * @return array<string, MethodMetadata> method name → metadata
     */
    public function scan(string $className): array
    {
        $result = [];

        foreach (new \ReflectionClass($className)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isAbstract() || $method->isConstructor()) {
                continue;
            }

            $metadata = $this->extractMetadata($method);

            if ($metadata !== null) {
                $result[$method->getName()] = $metadata;
            }
        }

        return $result;
    }

    /** Null when the method carries no observability attribute. */
    public function wrapMethod(object $service, string $methodName): ?InstrumentedCallable
    {
        $metadata = $this->extractMetadata(new \ReflectionMethod($service, $methodName));

        return $metadata === null ? null : $this->buildCallable($service, $metadata);
    }

    /** @return array<string, InstrumentedCallable> method name → wrapper */
    public function wrapAll(object $service): array
    {
        $wrapped = [];

        foreach ($this->scan($service::class) as $methodName => $metadata) {
            $wrapped[$methodName] = $this->buildCallable($service, $metadata);
        }

        return $wrapped;
    }

    /**
     * The service itself when nothing is annotated; otherwise an explicit
     * proxy that is NOT type-compatible with the service (ADR-008).
     *
     * @template T of object
     * @param T $service
     * @return T|ObservabilityProxy
     */
    public function createProxy(object $service): object
    {
        $wrapped = $this->wrapAll($service);

        return $wrapped === [] ? $service : new ObservabilityProxy($service, $wrapped);
    }

    // ── Extraction ───────────────────────────────────────────────────────

    private function extractMetadata(\ReflectionMethod $method): ?MethodMetadata
    {
        $traced = self::attribute($method, Traced::class);
        $metered = self::attribute($method, Metered::class);
        $logged = self::attribute($method, Logged::class);
        $observable = self::attribute($method, Observable::class);

        if ($observable !== null) {
            $traced ??= $observable->toTraced();
            $metered ??= $observable->toMetered();
            $logged ??= $observable->toLogged();
        }

        if ($traced === null && $metered === null && $logged === null) {
            return null;
        }

        $class = $method->getDeclaringClass();

        return new MethodMetadata(
            className: $class->getName(),
            methodName: $method->getName(),
            traced: $traced,
            metered: $metered,
            logged: $logged,
            defaultSpanName: self::snakeCase($class->getShortName()) . '.' . self::snakeCase($method->getName()),
        );
    }

    /**
     * @template A of object
     * @param class-string<A> $attributeClass
     * @return A|null
     */
    private static function attribute(\ReflectionMethod $method, string $attributeClass): ?object
    {
        $attributes = $method->getAttributes($attributeClass);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }

    // ── Building ─────────────────────────────────────────────────────────

    private function buildCallable(object $service, MethodMetadata $metadata): InstrumentedCallable
    {
        $method = new \ReflectionMethod($service, $metadata->methodName);

        return new InstrumentedCallable(callable: $method->getClosure($service), metadata: $metadata, telemetry: $this->telemetry);
    }

    private static function snakeCase(string $input): string
    {
        return strtolower((string) preg_replace(pattern: '/[A-Z]/', replacement: '_$0', subject: lcfirst($input)));
    }
}
