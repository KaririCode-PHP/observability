<?php

declare(strict_types=1);

/**
 * CycloneDX 1.5 SBOM of the runtime dependencies (Spec V4.3.3 §32), built
 * from composer.lock so it lists exactly what an install resolves.
 *
 * Usage: php tools/sbom.php [--lock=composer.lock] [--output=build/sbom.cdx.json] [--dev]
 * Without --output the document goes to stdout. --dev adds packages-dev.
 */

$options = getopt('', ['lock::', 'output::', 'dev']);
$root = dirname(__DIR__);
$lockPath = is_string($options['lock'] ?? null) ? $options['lock'] : "{$root}/composer.lock";

if (!is_file($lockPath)) {
    fwrite(STDERR, "SBOM: {$lockPath} not found; run composer update first.\n");
    exit(1);
}

$lock = json_decode((string) file_get_contents($lockPath), true, flags: JSON_THROW_ON_ERROR);
$manifest = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
$packages = [...($lock['packages'] ?? []), ...(isset($options['dev']) ? ($lock['packages-dev'] ?? []) : [])];

$purl = static function (string $name, string $version): string {
    [$vendor, $package] = explode('/', $name, 2) + [1 => ''];

    return sprintf('pkg:composer/%s/%s@%s', rawurlencode($vendor), rawurlencode($package), rawurlencode(ltrim($version, 'v')));
};

$components = [];
foreach ($packages as $package) {
    $name = (string) $package['name'];
    $version = (string) $package['version'];
    $component = [
        'type'     => 'library',
        'bom-ref'  => $purl($name, $version),
        'group'    => explode('/', $name)[0],
        'name'     => explode('/', $name)[1] ?? $name,
        'version'  => ltrim($version, 'v'),
        'purl'     => $purl($name, $version),
        'licenses' => array_map(static fn(string $id): array => ['license' => ['id' => $id]], $package['license'] ?? []),
    ];
    $hash = $package['dist']['shasum'] ?? '';
    if (is_string($hash) && $hash !== '') {
        $component['hashes'] = [['alg' => 'SHA-1', 'content' => $hash]];
    }
    $reference = $package['source']['url'] ?? null;
    if (is_string($reference)) {
        $component['externalReferences'] = [['type' => 'vcs', 'url' => $reference]];
    }
    $components[] = $component;
}

$bytes = new Random\Randomizer()->getBytes(16);
$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
$uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

$document = [
    'bomFormat'    => 'CycloneDX',
    'specVersion'  => '1.5',
    'serialNumber' => "urn:uuid:{$uuid}",
    'version'      => 1,
    'metadata'     => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'tools'     => ['components' => [['type' => 'application', 'name' => 'tools/sbom.php']]],
        'component' => [
            'type'    => 'library',
            'bom-ref' => 'pkg:composer/' . $manifest['name'],
            'name'    => $manifest['name'],
            'purl'    => 'pkg:composer/' . $manifest['name'],
            'licenses' => [['license' => ['id' => $manifest['license'] ?? 'NOASSERTION']]],
        ],
    ],
    'components'   => $components,
];

$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
$output = $options['output'] ?? null;
if (is_string($output)) {
    @mkdir(dirname($output), 0o755, true);
    file_put_contents($output, $json);
    fwrite(STDOUT, sprintf("SBOM: %d components written to %s\n", count($components), $output));
} else {
    fwrite(STDOUT, $json);
}
