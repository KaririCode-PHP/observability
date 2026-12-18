<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\LoggerAdapter;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Enum\LogLevel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel as PsrLevel;

final class LoggerAdapterTest extends TestCase
{
    private NullHandler $handler;

    private LoggerAdapter $logger;

    protected function setUp(): void
    {
        $this->handler = new NullHandler(capture: true);
        $inner = new StructuredLogger(LogLevel::Debug);
        $inner->addHandler($this->handler);
        $this->logger = new LoggerAdapter($inner);
    }

    #[Test]
    public function everyPsrLevelMapsToTheSameRfc5424Level(): void
    {
        foreach ([PsrLevel::EMERGENCY, PsrLevel::ALERT, PsrLevel::CRITICAL, PsrLevel::ERROR, PsrLevel::WARNING, PsrLevel::NOTICE, PsrLevel::INFO, PsrLevel::DEBUG] as $level) {
            $this->logger->log($level, $level);
        }

        $levels = array_map(static fn($entry): string => strtolower($entry->level->name), $this->handler->captured());
        self::assertSame(['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'], $levels);
    }

    #[Test]
    public function stringableMessagesAndIntegerKeysAreAccepted(): void
    {
        $message = new class implements \Stringable {
            public function __toString(): string
            {
                return 'Order {id} paid';
            }
        };

        $this->logger->info($message, ['id' => 42, 7 => 'positional']);

        $entry = $this->handler->captured()[0] ?? self::fail('One entry expected');
        self::assertSame('Order {id} paid', $entry->message, 'Placeholders stay for the sink');
        self::assertSame(['id' => 42, '7' => 'positional'], array_intersect_key($entry->context, ['id' => 0, '7' => 0]));
    }

    #[Test]
    public function anUnknownLevelIsRejectedAsPsr3Requires(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->logger->log('verbose', 'never written');
    }
}
