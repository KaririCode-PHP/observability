<?php

declare(strict_types=1);

/**
 * Secret scan of the security gate (Spec V4.3.3 §24, §29 G6).
 *
 * Looks for credentials that must never be committed: private keys, cloud
 * and VCS tokens, and assignments of long literal values to names such as
 * password, secret or token. Test fixtures that need a fake credential mark
 * the line with `secret-scan: allow`.
 *
 * Usage: php tools/secret-scan.php [paths...]   (default: src tests docs tools benchmarks)
 * Exit status: 0 clean, 1 findings.
 */

const PATTERNS = [
    'private key'          => '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----/',
    'AWS access key'       => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
    'GitHub token'         => '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',
    'Slack token'          => '/\bxox[abprs]-[A-Za-z0-9-]{10,}\b/',
    'Google API key'       => '/\bAIza[0-9A-Za-z_-]{35}\b/',
    'Stripe live key'      => '/\b(?:sk|rk)_live_[0-9A-Za-z]{16,}\b/',
    'credential assignment' => '/(?i)\b(?:password|passwd|secret|api[_-]?key|access[_-]?token|auth[_-]?token)\b["\']?\s*(?:=>|=|:)\s*["\'][^"\'\s$]{16,}["\']/',
];

$paths = array_slice($argv, 1) ?: ['src', 'tests', 'docs', 'tools', 'benchmarks'];
$root = dirname(__DIR__);
$findings = 0;

foreach ($paths as $path) {
    $absolute = str_starts_with($path, '/') ? $path : "{$root}/{$path}";
    if (!file_exists($absolute)) {
        continue;
    }
    $files = is_dir($absolute)
        ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS))
        : [new SplFileInfo($absolute)];

    foreach ($files as $file) {
        if (!in_array($file->getExtension(), ['php', 'md', 'json', 'yml', 'yaml', 'neon', 'xml', 'dist', 'txt'], true)) {
            continue;
        }
        foreach (file($file->getPathname()) ?: [] as $number => $line) {
            if (str_contains($line, 'secret-scan: allow')) {
                continue;
            }
            foreach (PATTERNS as $label => $pattern) {
                if (preg_match($pattern, $line) === 1) {
                    $findings++;
                    $shown = str_starts_with($file->getPathname(), $root . '/') ? substr($file->getPathname(), strlen($root) + 1) : $file->getPathname();
                    fwrite(STDERR, sprintf("%s:%d: possible %s\n", $shown, $number + 1, $label));
                }
            }
        }
    }
}

fwrite(STDOUT, $findings === 0 ? "Secret scan: clean\n" : "Secret scan: {$findings} finding(s)\n");
exit($findings === 0 ? 0 : 1);
