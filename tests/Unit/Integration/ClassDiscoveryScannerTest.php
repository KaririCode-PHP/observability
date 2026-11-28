<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Attribute\Handler\ObservabilityProxy;
use KaririCode\Observability\Attribute\Handler\ServiceInstrumentor;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Integration\ClassDiscoveryScanner;
use KaririCode\Observability\Tests\Fixtures\Attribute\StubService;
use KaririCode\Observability\Tests\Fixtures\Container\ArrayContainer;
use PHPUnit\Framework\TestCase;

final class ClassDiscoveryScannerTest extends TestCase
{
    public function testScanClassesKeepsOnlyAnnotatedClasses(): void
    {
        $scanner = new ClassDiscoveryScanner(new ServiceInstrumentor());

        self::assertSame([StubService::class], array_keys($scanner->scanClasses([StubService::class, \stdClass::class])));
    }

    public function testProxyIsRegisteredUnderAnAliasAndTheServiceIsUntouched(): void
    {
        $service = new StubService();
        $container = new ArrayContainer();
        $container->instance(StubService::class, $service);

        $registered = new ClassDiscoveryScanner(new ServiceInstrumentor())
            ->registerClassesInContainer($container, [StubService::class]);

        self::assertSame(1, $registered);
        self::assertSame($service, $container->get(StubService::class));

        $proxy = $container->get(ClassDiscoveryScanner::proxyId(StubService::class));
        if (!$proxy instanceof ObservabilityProxy) {
            self::fail('The alias must resolve to an ObservabilityProxy');
        }
        self::assertSame($service, $proxy->unwrap());
        self::assertSame('processed:A-1', $proxy->__call('processOrder', ['A-1']));
    }

    public function testDirectoryScanWithoutDiscoveryFailsLoudly(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8204);

        new ClassDiscoveryScanner(new ServiceInstrumentor())->scan(['src']);
    }

    public function testDiscoveryResultsAreFilteredAndSummarized(): void
    {
        $discovery = static fn(string $attribute, array $directories): array => [StubService::class, 'App\\Missing\\Service'];
        $scanner = new ClassDiscoveryScanner(new ServiceInstrumentor(), $discovery);

        self::assertSame([StubService::class], array_keys($scanner->scan(['src'])));
        self::assertSame(
            ['classes' => 1, 'methods' => 5, 'traced' => 3, 'metered' => 3, 'logged' => 2],
            $scanner->summary(['src']),
        );
    }
}
