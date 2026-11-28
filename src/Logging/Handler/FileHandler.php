<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging\Handler;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Appends log entries to date-stamped files with optional rotation.
 *
 * File naming: {basePath}/{channel}-{Y-m-d}.log
 * Rotation: files older than maxDays are deleted on write.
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
                @mkdir($dir, 0o755, true);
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
