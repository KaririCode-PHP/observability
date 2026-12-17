<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-020). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// nyholm/psr7 is not a tool: the middleware tests need a PSR-7
// implementation that shares psr/http-message with the runtime, so it
// stays in require-dev and resolves in the same tree, with
// psr/http-factory ^1.1 (1.0.x raises PHP 8.4 deprecations).
return [
    // Specification 4.8.1 §13.4: the README's performance figures rest on this
    // workload, which reads what it produces (E-094); kcode perf:cachegrind
    // gates its instructions, with OPcache and with JIT, against the baseline
    // and fails when they grow more than 1% (E-078; ADR-022).
    'performance' => [
        'benchmarks' => [
            'observability' => ['script' => 'tools/quality/devkit-instructions.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
