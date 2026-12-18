<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Logging;

use Psr\Log\AbstractLogger;

/** A PSR-3 logger that keeps each record it receives, in order. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public private(set) array $records = [];

    /** @param array<mixed> $context */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
