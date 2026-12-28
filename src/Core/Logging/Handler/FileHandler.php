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
 * with mode 0755); it holds log files only, since rotate() deletes by
 * name pattern.
 *
 * Thread-safety: appends with one write per line; several processes may
 * append to the same file.
 *
 * Side effects: opens and appends to the day's file; rotate() deletes
 * every old file named `<channel>-*.log`, so rotating "app" also deletes
 * those of a channel "app-http".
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
        $pattern = $this->basePath . '/' . $channel . '-*.log';
        $cutoff = strtotime("-{$this->maxDays} days");

        $files = glob($pattern);
        foreach ($files === false ? [] : $files as $file) {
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
