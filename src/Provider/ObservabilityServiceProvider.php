<?php

declare(strict_types=1);

namespace KaririCode\Observability\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Observability\Attribute\Handler\DecoratorFactory;
use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
use KaririCode\Observability\Configuration\BreakerThresholds;
use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Configuration\SpanLimits;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Contract\Clock;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Contract\Tracer as TracerContract;
use KaririCode\Observability\Core\Exporter\BatchExporter;
use KaririCode\Observability\Core\Exporter\NullExporter;
use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Logging\Handler\StreamHandler;
use KaririCode\Observability\Core\Logging\LoggerAdapter;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Sampling\AlwaysOffSampler;
use KaririCode\Observability\Core\Sampling\AlwaysOnSampler;
use KaririCode\Observability\Core\Sampling\ParentBasedSampler;
use KaririCode\Observability\Core\Sampling\TraceIdRatioSampler;
use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Core\SystemClock;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Exception\DecoratorCacheUnwritableException;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\Exception\ProviderNotRegisteredException;
use KaririCode\Observability\Exception\RedactionRequiredException;
use KaririCode\Observability\Exception\ServiceTargetMissingException;
use KaririCode\Observability\Exception\UnexpectedServiceTypeException;
use KaririCode\Observability\Integration\ApplicationLogHandler;
use KaririCode\Observability\Integration\CircuitBreakingExporter;
use KaririCode\Observability\Integration\ClassDiscoveryScanner;
use KaririCode\Observability\Integration\CurrentTraceparent;
use KaririCode\Observability\Integration\RateLimitedLogger;
use KaririCode\Observability\ValueObject\Resource;
use Psr\Log\LoggerInterface;

/**
 * Builds and wires every observability service from one config array, as
 * a kariricode/contract 2.11 ServiceProvider.
 *
 * Factories cache their instance, so the facade and services resolved on
 * their own share state. Spans leave the process through one chain, built
 * once by exporterFactory() and used by the tracer:
 *
 *     Tracer → BatchExporter → [CircuitBreakingExporter] → exporter
 *
 * where the exporter is `tracing.exporter`, an OtlpJsonExporter for
 * `tracing.otlp_endpoint`, or NullExporter. A shutdown function flushes and
 * closes the chain at process exit; no signal handlers are installed.
 *
 * register() only binds, never resolves. A ContextStorage or PSR-3 logger
 * the container already has (the runtime's, the application's) is kept;
 * otherwise this provider binds FiberContextStorage and LoggerAdapter. boot()
 * registers optional instrumentation and logs, instead of throwing, when
 * that fails.
 *
 * Preconditions: register() runs before boot() (ProviderNotRegisteredException
 * otherwise); config values have the types below, and production keeps log
 * redaction on (RedactionRequiredException otherwise).
 *
 * Thread-safety: one provider per process; the cached services are shared
 * by its fibers.
 *
 * Side effects: boot() binds proxies and decorators and registers one
 * shutdown function.
 *
 * Example:
 *
 *     $provider = new ObservabilityServiceProvider(['service_name' => 'checkout']);
 *     $provider->register($container);
 *     $provider->boot();
 *
 * References: ADR-012, ADR-013, SPEC-001 §9.
 *
 * @phpstan-type TracingConfig array{
 *     enabled?: bool,
 *     sample_rate?: float,
 *     batch_size?: int,
 *     max_attributes?: int,
 *     max_events?: int,
 *     exporter?: Exporter,
 *     otlp_endpoint?: string,
 *     otlp_headers?: array<string, string>,
 *     otlp_timeout_ms?: int,
 *     circuit_breaker?: bool|CircuitBreaker,
 *     cb_threshold?: int,
 *     cb_cooldown?: int,
 *     retry_policy?: RetryPolicy,
 * }
 * @phpstan-type LoggingConfig array{
 *     level?: string,
 *     channel?: string,
 *     redaction?: bool,
 *     stream?: string,
 *     application_logger?: bool,
 *     rate_limit?: float,
 *     rate_limiter?: RateLimiter,
 * }
 * @phpstan-type InstrumentationConfig array{
 *     classes?: list<class-string>,
 *     decorate?: array<class-string, class-string>,
 *     cache_dir?: string,
 *     scan_dirs?: list<string>,
 *     discovery?: \Closure(class-string, list<string>): mixed,
 * }
 * @phpstan-type ProviderConfig array{
 *     service_name?: string,
 *     service_version?: string,
 *     environment?: string,
 *     logging?: LoggingConfig,
 *     tracing?: TracingConfig,
 *     metrics?: array{buckets?: list<float>},
 *     instrumentation?: InstrumentationConfig,
 * }
 *
 * @api
 */
final class ObservabilityServiceProvider implements ServiceProvider
{
    private ?BindableContainer $container = null;

    private bool $externalContextStorage = false;

    private bool $externalLogger = false;

    private ?Clock $clock = null;

    private ?ContextStorage $contextStorage = null;

    private ?Resource $resource = null;

    private ?Sampler $sampler = null;

    private ?MetricCollector $metrics = null;

    private ?Exporter $exporter = null;

    private ?TracerContract $tracer = null;

    private ?Logger $logger = null;

    private ?Propagator $propagator = null;

    private ?ObservabilityFacade $facade = null;

    private ?SecurityEventRecorder $securityEvents = null;

    private bool $shutdownRegistered = false;

    /** @param ProviderConfig $config */
    public function __construct(
        private readonly array $config = [],
    ) {}

    /** @return array<string, \Closure(): object> service id → factory */
    public function definitions(): array
    {
        return [
            Clock::class           => $this->clockFactory(...),
            ContextStorage::class  => $this->contextStorageFactory(...),
            Resource::class        => $this->resourceFactory(...),
            Sampler::class         => $this->samplerFactory(...),
            MetricCollector::class => $this->metricCollectorFactory(...),
            Exporter::class        => $this->exporterFactory(...),
            TracerContract::class          => $this->tracerFactory(...),
            Logger::class          => $this->loggerFactory(...),
            LoggerInterface::class => $this->loggerAdapterFactory(...),
            Propagator::class      => $this->propagatorFactory(...),
            CurrentTraceparent::class => $this->currentTraceparentFactory(...),
            Observability::class   => $this->observabilityFactory(...),
            SecurityEventRecorder::class => $this->securityEventRecorderFactory(...),
        ];
    }

    // ── Factories ────────────────────────────────────────────────────────

    public function clockFactory(): Clock
    {
        return $this->clock ??= new SystemClock();
    }

    public function contextStorageFactory(): ContextStorage
    {
        if ($this->contextStorage !== null) {
            return $this->contextStorage;
        }

        if ($this->externalContextStorage && $this->container !== null) {
            $storage = $this->container->get(ContextStorage::class);

            return $this->contextStorage = $storage instanceof ContextStorage
                ? $storage
                : throw UnexpectedServiceTypeException::entryOfAnotherType(ContextStorage::class, ContextStorage::class);
        }

        return $this->contextStorage = new FiberContextStorage();
    }

    public function resourceFactory(): Resource
    {
        return $this->resource ??= Resource::detect(
            serviceName: $this->config['service_name'] ?? 'unknown',
            serviceVersion: $this->config['service_version'] ?? '0.0.0',
            environment: $this->config['environment'] ?? 'production',
        );
    }

    public function samplerFactory(): Sampler
    {
        if ($this->sampler === null) {
            $rate = $this->config['tracing']['sample_rate'] ?? 1.0;
            $root = $rate >= 1.0 ? new AlwaysOnSampler() : new TraceIdRatioSampler(max(0.0, $rate));
            $this->sampler = new ParentBasedSampler($root);
        }

        return $this->sampler;
    }

    public function metricCollectorFactory(): MetricCollector
    {
        return $this->metrics ??= new MetricRegistry($this->config['metrics']['buckets'] ?? []);
    }

    /** The export chain shared by the tracer and the shutdown flush. */
    public function exporterFactory(): Exporter
    {
        if ($this->exporter !== null) {
            return $this->exporter;
        }

        $tracing = $this->config['tracing'] ?? [];
        $exporter = $this->withCircuitBreaker($tracing['exporter'] ?? $this->otlpExporter($tracing) ?? new NullExporter(), $tracing);

        return $this->exporter = new BatchExporter(delegate: $exporter, batchSize: $tracing['batch_size'] ?? 512, retryPolicy: $tracing['retry_policy'] ?? null);
    }

    public function tracerFactory(): TracerContract
    {
        if ($this->tracer !== null) {
            return $this->tracer;
        }

        $tracing = $this->config['tracing'] ?? [];
        $enabled = $tracing['enabled'] ?? true;

        return $this->tracer = new Tracer(
            exporter: $enabled ? $this->exporterFactory() : null,
            options: new TracerOptions(
                batchSize: $tracing['batch_size'] ?? 512,
                sampler: $enabled ? $this->samplerFactory() : new AlwaysOffSampler(),
                spanLimits: new SpanLimits(
                    maxAttributes: $tracing['max_attributes'] ?? 128,
                    maxEvents: $tracing['max_events'] ?? 128,
                ),
                resource: $this->resourceFactory(),
            ),
            contextStorage: $this->contextStorageFactory(),
            clock: $this->clockFactory(),
        );
    }

    public function loggerFactory(): Logger
    {
        if ($this->logger !== null) {
            return $this->logger;
        }

        $logging = $this->config['logging'] ?? [];

        return $this->logger = $this->rateLimited($this->structuredLogger($logging), $logging);
    }

    /**
     * Recorder of security events on a `security` channel that accepts Info
     * and above and is never rate limited (ADR-018).
     */
    public function securityEventRecorderFactory(): SecurityEventRecorder
    {
        return $this->securityEvents ??= new SecurityEventRecorder(
            $this->structuredLogger(logging: $this->config['logging'] ?? [], channel: 'security', minimumLevel: LogLevel::Info),
            $this->metricCollectorFactory(),
        );
    }

    /** PSR-3 view of loggerFactory() for components typed against Psr\Log. */
    public function loggerAdapterFactory(): LoggerInterface
    {
        return new LoggerAdapter($this->loggerFactory());
    }

    /**
     * The W3C traceparent of the active span, for the TraceContextProcessor
     * of kariricode/logging or any component that stamps its records with
     * the trace (ADR-023).
     */
    public function currentTraceparentFactory(): CurrentTraceparent
    {
        return new CurrentTraceparent($this->tracerFactory());
    }

    public function propagatorFactory(): Propagator
    {
        return $this->propagator ??= new W3CTraceContext();
    }

    public function observabilityFactory(): Observability
    {
        if ($this->facade !== null) {
            return $this->facade;
        }

        $facade = new ObservabilityFacade(
            logger: $this->loggerFactory(),
            metrics: $this->metricCollectorFactory(),
            tracer: $this->tracerFactory(),
        );
        $this->registerShutdown($facade);

        return $this->facade = $facade;
    }

    public function instrumentorFactory(): ServiceInstrumentor
    {
        return new ServiceInstrumentor(
            tracer: $this->tracerFactory(),
            metrics: $this->metricCollectorFactory(),
            logger: $this->loggerFactory(),
            clock: $this->clockFactory(),
        );
    }

    /**
     * Decorator factory writing generated classes to
     * `instrumentation.cache_dir` (ADR-008).
     *
     * @throws DecoratorCacheUnwritableException when no cache directory is configured
     */
    public function decoratorFactory(): DecoratorFactory
    {
        $directory = $this->config['instrumentation']['cache_dir'] ?? '';
        if ($directory === '') {
            throw DecoratorCacheUnwritableException::notAWritableDirectory();
        }

        return new DecoratorFactory($this->instrumentorFactory(), $directory);
    }

    // ── Container integration ────────────────────────────────────────────

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $this->container = $container;

        foreach ($this->definitions() as $id => $factory) {
            if (($id === ContextStorage::class || $id === LoggerInterface::class) && $container->has($id)) {
                $this->externalContextStorage = $this->externalContextStorage || $id === ContextStorage::class;
                $this->externalLogger = $this->externalLogger || $id === LoggerInterface::class;

                continue; // The runtime or the application already provides it
            }

            $container->bind(abstract: $id, concrete: $factory, singleton: true);
        }
    }

    #[\Override]
    public function boot(): void
    {
        $container = $this->container ?? throw ProviderNotRegisteredException::bootBeforeRegister();
        $observability = $this->observabilityFactory();

        try {
            $this->registerInstrumentation($container, $this->config['instrumentation'] ?? []);
        } catch (\Throwable $failure) {
            // Instrumentation is optional: the application boots, and the reason is logged
            $observability->log(level: LogLevel::Warning, message: 'Observability instrumentation was not registered', context: [
                'exception' => $failure::class,
                'code'      => $failure->getCode(),
            ]);
        }
    }

    /**
     * Provider configured from a key reader — for example
     * kariricode/configurator's `$configurator->get(...)`, with the defaults
     * of ObservabilityConfigProvider loaded. The reader receives the full key
     * (`observability.tracing.sample_rate`) and a default; values of the
     * wrong type and readers that throw fall back to the default.
     *
     * @param \Closure(string, mixed): mixed $read
     */
    public static function fromConfigReader(\Closure $read): self
    {
        $value = static function (string $key, mixed $default) use ($read): mixed {
            try {
                return $read("observability.{$key}", $default);
            } catch (\Throwable) {
                return $default;
            }
        };
        $string = static fn(string $key, string $default): string => is_string($found = $value($key, $default)) ? $found : $default;
        $float = static fn(string $key, float $default): float => is_numeric($found = $value($key, $default)) ? (float) $found : $default;
        $int = static fn(string $key, int $default): int => is_numeric($found = $value($key, $default)) ? (int) $found : $default;
        $bool = static fn(string $key, bool $default): bool => is_bool($found = $value($key, $default)) ? $found : $default;
        $buckets = $value('metrics.buckets', []);

        return new self([
            'service_name'    => $string('service_name', 'unknown'),
            'service_version' => $string('service_version', '0.0.0'),
            'environment'     => $string('environment', 'production'),
            'logging'         => [
                'level'     => $string('logging.level', 'Debug'),
                'channel'   => $string('logging.channel', 'app'),
                'redaction' => $bool('logging.redaction', true),
                'stream'    => $string('logging.stream', 'php://stderr'),
                'application_logger' => $bool('logging.application_logger', false),
            ],
            'tracing' => [
                'enabled'         => $bool('tracing.enabled', true),
                'sample_rate'     => $float('tracing.sample_rate', 1.0),
                'batch_size'      => $int('tracing.batch_size', 512),
                'max_attributes'  => $int('tracing.max_attributes', 128),
                'max_events'      => $int('tracing.max_events', 128),
                'otlp_endpoint'   => $string('tracing.otlp_endpoint', ''),
                'otlp_timeout_ms' => $int('tracing.otlp_timeout_ms', 10_000),
                'circuit_breaker' => $bool('tracing.circuit_breaker', false),
            ],
            'metrics' => [
                'buckets' => is_array($buckets) ? array_values(array_map(floatval(...), array_filter($buckets, is_numeric(...)))) : [],
            ],
        ]);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @param TracingConfig $tracing */
    private function withCircuitBreaker(Exporter $exporter, array $tracing): Exporter
    {
        $breaker = $tracing['circuit_breaker'] ?? false;
        if ($breaker === false) {
            return $exporter;
        }

        return new CircuitBreakingExporter(
            delegate: $exporter,
            circuitBreaker: $breaker instanceof CircuitBreaker ? $breaker : null,
            thresholds: new BreakerThresholds($tracing['cb_threshold'] ?? 5, $tracing['cb_cooldown'] ?? 30),
            clock: $this->clockFactory(),
        );
    }

    /** @param LoggingConfig $logging */
    private function structuredLogger(array $logging, ?string $channel = null, ?LogLevel $minimumLevel = null): StructuredLogger
    {
        $logger = new StructuredLogger(
            minimumLevel: $minimumLevel ?? $this->resolveLogLevel($logging['level'] ?? 'Debug'),
            channel: $channel ?? $logging['channel'] ?? 'app',
            clock: $this->clockFactory(),
        );
        $logger->addProcessor(new ContextEnrichmentProcessor($this->contextStorageFactory()));
        if ($this->redactionEnabled($logging)) {
            $logger->addProcessor(new RedactionProcessor());
        }
        $logger->addHandler(($logging['application_logger'] ?? false)
            ? new ApplicationLogHandler($this->applicationLogger())
            : new StreamHandler($logging['stream'] ?? 'php://stderr'));

        return $logger;
    }

    /**
     * The PSR-3 logger the application bound before register(), which
     * logging.application_logger writes through (ADR-023).
     *
     * @throws InvalidSettingException when the application bound none
     * @throws UnexpectedServiceTypeException when the entry is not a LoggerInterface
     */
    private function applicationLogger(): LoggerInterface
    {
        if (!$this->externalLogger || $this->container === null) {
            throw InvalidSettingException::applicationLoggerMissing();
        }

        $logger = $this->container->get(LoggerInterface::class);

        return $logger instanceof LoggerInterface ? $logger : throw UnexpectedServiceTypeException::entryOfAnotherType(LoggerInterface::class, LoggerInterface::class);
    }

    /**
     * Redaction is on by default and cannot be switched off in production,
     * where logs leave the host (ASVS 5.0 V16, ADR-017).
     *
     * @param LoggingConfig $logging
     * @throws RedactionRequiredException
     */
    private function redactionEnabled(array $logging): bool
    {
        $enabled = $logging['redaction'] ?? true;
        if (!$enabled && ($this->config['environment'] ?? 'production') === 'production') {
            throw RedactionRequiredException::disabledInProduction();
        }

        return $enabled;
    }

    /** @param LoggingConfig $logging */
    private function rateLimited(Logger $logger, array $logging): Logger
    {
        $limiter = $logging['rate_limiter'] ?? null;
        $rate = $logging['rate_limit'] ?? null;
        if ($limiter === null && $rate === null) {
            return $logger;
        }

        return new RateLimitedLogger(
            delegate: $logger,
            rateLimiter: $limiter,
            rate: $rate === null ? null : new LogRate($rate, 2.0 * $rate),
            clock: $this->clockFactory(),
        );
    }

    /** @param InstrumentationConfig $instrumentation */
    private function registerInstrumentation(BindableContainer $container, array $instrumentation): void
    {
        $finder = $instrumentation['discovery'] ?? null;
        $scanner = new ClassDiscoveryScanner($this->instrumentorFactory(), $finder);

        $classes = $instrumentation['classes'] ?? [];
        if ($classes !== []) {
            $scanner->registerClassesInContainer($container, $classes);
        }

        $this->registerDecorators($container, $instrumentation['decorate'] ?? []);

        $directories = $instrumentation['scan_dirs'] ?? [];
        if ($directories !== [] && $finder !== null) {
            $scanner->registerInContainer($container, $directories);
        }
    }

    /** @param TracingConfig $tracing */
    private function otlpExporter(array $tracing): ?Exporter
    {
        $endpoint = $tracing['otlp_endpoint'] ?? '';

        return $endpoint === '' ? null : new OtlpJsonExporter(
            endpoint: $endpoint,
            resource: $this->resourceFactory(),
            timeoutMs: $tracing['otlp_timeout_ms'] ?? 10_000,
            headers: $tracing['otlp_headers'] ?? [],
        );
    }

    /**
     * Binds each interface to a generated decorator of its implementation.
     * The decorator implements the interface, so replacing the binding is
     * type-safe; the implementation must resolve under its own class id.
     *
     * @param array<class-string, class-string> $bindings interface → implementation
     */
    private function registerDecorators(BindableContainer $container, array $bindings): void
    {
        foreach ($bindings as $interface => $implementation) {
            $container->bind(abstract: $interface, concrete: function () use ($container, $interface, $implementation): object {
                $service = $container->get($implementation);
                if (!is_object($service)) {
                    throw ServiceTargetMissingException::noObjectFor($implementation);
                }

                return $this->decoratorFactory()->decorate($service, $interface);
            }, singleton: true);
        }
    }

    private function registerShutdown(ObservabilityFacade $facade): void
    {
        if ($this->shutdownRegistered) {
            return;
        }

        $exporter = $this->exporterFactory();
        register_shutdown_function(static function () use ($facade, $exporter): void {
            $facade->shutdown(); // Drains the tracer and every batching layer
            try {
                $exporter->shutdown();
            } catch (\Throwable) {
                // Fail-open at process exit
            }
        });

        $this->shutdownRegistered = true;
    }

    private function resolveLogLevel(string $name): LogLevel
    {
        foreach (LogLevel::cases() as $case) {
            if (strcasecmp($case->name, $name) === 0) {
                return $case;
            }
        }

        return LogLevel::Debug;
    }
}
