<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core;

/**
 * The version of this package, as telemetry reports it: `sdkVersion` of the
 * Resource and the scope of the OTLP payload.
 *
 * Preconditions: it changes in the commit that adds the version heading to
 * CHANGELOG.md; PackageVersionTest compares the two.
 *
 * Thread-safety: a constant.
 *
 * Side effects: none.
 *
 * Example: `new Resource('checkout')->sdkVersion` is
 * `PackageVersion::CURRENT`.
 *
 * References: OpenTelemetry semantic conventions, `telemetry.sdk.version`.
 *
 * @internal
 */
final readonly class PackageVersion
{
    public const string CURRENT = '7.0.1';
}
