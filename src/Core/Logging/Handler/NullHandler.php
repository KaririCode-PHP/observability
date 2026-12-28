<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\Logging\Handler;

use KaririCode\Observability\Contract\LogHandler;
use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Discards log entries, or keeps them in memory when capture is on, so a
 * test can assert what was logged.
 *
 * Preconditions: none; captured() returns the entries in order.
 *
 * Thread-safety: the capture buffer is not synchronized; one instance per
 * test.
 *
 * Side effects: with capture on, keeps every entry in memory until reset().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\Logging\Handler\NullHandler;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 *
 * $handler = new NullHandler(capture: true);
 * $logger = new StructuredLogger();
 * $logger->addHandler($handler);
 *
 * $logger->info('hello');
 *
 * assert($handler->captured()[0]->message === 'hello');
 * $handler->reset();
 * assert($handler->captured() === []);
 * ```
 *
 * References: SPEC-001 §7.
 *
 * @api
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
