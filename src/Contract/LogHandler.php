<?php

declare(strict_types=1);

namespace KaririCode\Observability\Contract;

use KaririCode\Observability\ValueObject\LogEntry;

/**
 * Handles a single log entry for a specific output destination.
 *
 * Implementations write log entries to files, streams, network
 * sockets, or external services. A handler MUST NOT throw —
 * failures degrade silently so sibling handlers can still execute.
 */
interface LogHandler
{
    public function handle(LogEntry $entry): void;
}
