<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Handler;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Writes formatted log entries to a PHP stream resource.
 *
 * Supports php://stderr, php://stdout, or any fopen-compatible URI.
 * The stream is opened lazily on first write and closed on __destruct,
 * except stderr and stdout, which belong to the process.
 *
 * Preconditions: the URI can be opened for appending; otherwise the first
 * write throws LogHandlerException (8230).
 *
 * Thread-safety: one stream per instance.
 *
 * Side effects: opens the stream once and writes one line per entry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\StreamHandler;
 * use KaririCode\Observability\Enum\LogLevel;
 * use KaririCode\Observability\ValueObject\LogEntry;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * assert($file !== false);
 *
 * $handler = new StreamHandler($file);
 * $handler->handle(LogEntry::create(LogLevel::Error, 'Payment declined', ['order_id' => 7]));
 *
 * assert(str_contains((string) file_get_contents($file), '"level":"Error"'));
 * unlink($file);
 * ```
 *
 * References: SPEC-001 §7.
 *
 * @api
 */
final class StreamHandler implements LogHandler
{
    /** @var resource|null */
    private mixed $stream = null;

    private readonly JsonFormatter $formatter;

    public function __construct(
        private readonly string $streamUri = 'php://stderr',
        ?JsonFormatter $formatter = null,
    ) {
        $this->formatter = $formatter ?? new JsonFormatter();
    }

    #[\Override]
    public function handle(LogEntry $entry): void
    {
        $stream = $this->ensureStream();
        $line = $this->formatter->format($entry) . "\n";
        fwrite($stream, $line);
    }

    public function __invoke(LogEntry $entry): void
    {
        $this->handle($entry);
    }

    public function __destruct()
    {
        if ($this->stream !== null && $this->streamUri !== 'php://stderr' && $this->streamUri !== 'php://stdout') {
            fclose($this->stream);
        }
    }

    /** @return resource */
    private function ensureStream(): mixed
    {
        if ($this->stream === null) {
            $stream = @fopen($this->streamUri, 'a');
            if ($stream === false) {
                throw LogHandlerException::failed('StreamHandler');
            }
            $this->stream = $stream;
        }

        return $this->stream;
    }
}
