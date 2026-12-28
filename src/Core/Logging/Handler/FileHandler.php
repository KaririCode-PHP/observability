<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Handler;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Appends log entries to one file per channel and day:
 * {basePath}/{channel}-{Y-m-d}.log, one JSON line per entry.
 *
 * Writes never delete anything: rotate() removes the channel's files whose
 * last change is older than maxDays, and is meant for a scheduled job.
 *
 * Preconditions: basePath is writable, or creatable (the handler creates it
 * with mode 0755); every file there named as this handler names one is a
 * log file, since rotate() deletes by name.
 *
 * Thread-safety: appends with one write per line; several processes may
 * append to the same file.
 *
 * Side effects: opens and appends to the day's file; rotate() deletes the
 * old files named `<channel>-<Y-m-d>.log` and no other: rotating "app"
 * keeps those of a channel "app-http".
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\FileHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 *
 * $directory = sys_get_temp_dir() . '/logs-' . getmypid();
 * $logger = new StructuredLogger(channel: 'orders');
 * $logger->addHandler(new FileHandler($directory, maxDays: 30));
 *
 * $logger->info('Order placed');
 *
 * $file = $directory . '/orders-' . date('Y-m-d') . '.log';
 * assert(str_contains((string) file_get_contents($file), '"message":"Order placed"'));
 * unlink($file);
 * rmdir($directory);
 * ```
 *
 * References: SPEC-001 §7.
 *
 * @api
 */
final class FileHandler implements LogHandler
{
    private readonly JsonFormatter $formatter;

    /** @var array<string, resource> */
    private array $openFiles = [];

    public function __construct(
        private readonly string $basePath,
        private readonly int $maxDays = 14,
        ?JsonFormatter $formatter = null,
    ) {
        $this->formatter = $formatter ?? new JsonFormatter();
    }

    #[\Override]
    public function handle(LogEntry $entry): void
    {
        $path = $this->resolveFilePath($entry->channel);
        $stream = $this->openFile($path);
        fwrite($stream, $this->formatter->format($entry) . "\n");
    }

    public function __invoke(LogEntry $entry): void
    {
        $this->handle($entry);
    }

    public function __destruct()
    {
        foreach ($this->openFiles as $stream) {
            fclose($stream);
        }
    }

    public function rotate(string $channel = 'app'): void
    {
        $cutoff = strtotime("-{$this->maxDays} days");

        foreach ($this->filesOf($channel) as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function resolveFilePath(string $channel): string
    {
        return $this->basePath . '/' . $channel . '-' . date('Y-m-d') . '.log';
    }

    /** @return list<string> the paths resolveFilePath() has given for the channel, whatever the day */
    private function filesOf(string $channel): array
    {
        $prefix = $this->basePath . '/' . $channel . '-';
        $directory = dirname($prefix);
        $name = '/\A' . preg_quote(basename($prefix), '/') . '\d{4}-\d{2}-\d{2}\.log\z/';
        $entries = is_dir($directory) ? scandir($directory) : [];

        return array_map(
            static fn(string $file): string => $directory . '/' . $file,
            array_values(array_filter($entries === false ? [] : $entries, static fn(string $file): bool => preg_match($name, $file) === 1)),
        );
    }

    /** @return resource */
    private function openFile(string $path): mixed
    {
        if (!isset($this->openFiles[$path])) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir(directory: $dir, permissions: 0o755, recursive: true);
            }

            $stream = @fopen($path, 'a');
            if ($stream === false) {
                throw LogHandlerException::failed('FileHandler');
            }
            $this->openFiles[$path] = $stream;
        }

        return $this->openFiles[$path];
    }
}
