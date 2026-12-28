<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Conformance;

use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\ValueObject\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The version that telemetry reports is the newest one in CHANGELOG.md. */
final class PackageVersionTest extends TestCase
{
    #[Test]
    public function telemetryReportsTheNewestVersionOfTheChangelog(): void
    {
        preg_match('/^## \[(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\]/m', (string) file_get_contents(__DIR__ . '/../../CHANGELOG.md'), $release);
        $newest = $release[1] ?? self::fail('CHANGELOG.md has no version heading');

        /** @var array{resourceSpans: list<array{scopeSpans: list<array{scope: array{version: string}}>}>} $document */
        $document = json_decode(new OtlpJsonExporter('https://otel.internal/v1/traces')->encode([]), associative: true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($newest, new Resource('checkout')->sdkVersion);
        self::assertSame($newest, $document['resourceSpans'][0]['scopeSpans'][0]['scope']['version'] ?? null);
    }
}
