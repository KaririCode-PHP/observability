<?php

declare(strict_types=1);

namespace KaririCode\Observability\Logging\Handler;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Discards all log entries. Used in tests and as a default handler
 * when no logging backend is configured.
 */
final class NullHandler implements LogHandler
{
    /** @var list<LogEntry> Captured entries for assertion in tests. */
    private array $captured = [];

    private readonly bool $capture;

    public function __construct(bool $capture = false)
    {
        $this->capture = $capture;
    }

    #[\Override]
    public function handle(LogEntry $entry): void
    {
        if ($this->capture) {
            $this->captured[] = $entry;
        }
    }

    public function __invoke(LogEntry $entry): void
    {
        $this->handle($entry);
    }

    /** @return list<LogEntry> */
    public function captured(): array
    {
        return $this->captured;
    }

    public function reset(): void
    {
        $this->captured = [];
    }
}
