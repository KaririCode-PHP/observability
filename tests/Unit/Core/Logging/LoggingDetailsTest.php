<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Contract\LogProcessor;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\HealthCheck\Check\CacheCheck;
use KaririCode\Observability\Core\HealthCheck\HealthChecker;
use KaririCode\Observability\Core\HealthCheck\HealthResult;
use KaririCode\Observability\Core\Logging\BufferedLogger;
use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\Handler\StreamHandler;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\FingerprintProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Exception\LogHandlerException;
use KaririCode\Observability\Tests\Fixture\Clock\SteppingClock;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Exact outputs of the log pipeline and the health checker: the JSON line,
 * what a stream receives, fingerprints, enrichment, buffering thresholds,
 * measured durations and failure messages.
 */
final class LoggingDetailsTest extends TestCase
{
    private const string TRACE = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string SPAN = '00f067aa0ba902b7';

    #[Test]
    public function theJsonLineHasExactlyTheDocumentedFields(): void
    {
        $formatter = new JsonFormatter();
        $full = new LogEntry(LogLevel::Warning, 'Préço/total', ['path' => 'a/b'], 1_700_000_000.123456, self::TRACE, self::SPAN, 'billing');
        $bare = new LogEntry(LogLevel::Info, 'ok', [], 1_700_000_000.5);

        self::assertSame(
            '{"@timestamp":"2023-11-14T22:13:20.123456Z","level":"Warning","message":"Préço/total","channel":"billing","trace.id":"' . self::TRACE . '","span.id":"' . self::SPAN . '","context":{"path":"a/b"}}',
            $formatter->format($full),
        );
        self::assertSame('{"@timestamp":"2023-11-14T22:13:20.500000Z","level":"Info","message":"ok","channel":"app"}', $formatter->format($bare));
    }

    #[Test]
    public function aStreamReceivesOneLinePerEntryAndAnUnopenableOneFails(): void
    {
        $path = sys_get_temp_dir() . '/kc-observability-stream-' . bin2hex(random_bytes(4)) . '.log';
        $handler = new StreamHandler($path);
        $handler->handle(new LogEntry(LogLevel::Info, 'one', [], 1_700_000_000.0));
        $handler(new LogEntry(LogLevel::Info, 'two', [], 1_700_000_000.0));
        unset($handler); // The destructor closes the file, flushing both lines

        $lines = explode("\n", (string) file_get_contents($path));
        unlink($path);
        self::assertSame(['one', 'two', ''], array_map(self::message(...), $lines));

        $this->expectException(LogHandlerException::class);
        $this->expectExceptionCode(8230);
        new StreamHandler('/nonexistent-directory-for-kc-tests/app.log')->handle(new LogEntry(LogLevel::Info, 'x'));
    }

    #[Test]
    public function fingerprintsIgnoreIdsNumbersAndSpacingButNotTheLevel(): void
    {
        $processor = new FingerprintProcessor();
        $fingerprint = static fn(LogLevel $level, string $message): mixed => $processor->process(new LogEntry($level, $message))->context['log.fingerprint'] ?? null;

        $expected = md5('Error:Order <UUID> failed after <N> tries');
        self::assertSame($expected, $fingerprint(LogLevel::Error, ' Order 123e4567-e89b-12d3-a456-426614174000 failed after 3  tries '));
        self::assertSame($expected, $fingerprint(LogLevel::Error, 'Order 9b2a6f1e-0c4d-4a8b-9e1f-2a3b4c5d6e7f failed after 12 tries'));
        self::assertNotSame($expected, $fingerprint(LogLevel::Warning, 'Order 9b2a6f1e-0c4d-4a8b-9e1f-2a3b4c5d6e7f failed after 12 tries'));
    }

    #[Test]
    public function enrichmentKeepsTheEntryContextAndAddsTheRealHostAndPid(): void
    {
        $entry = new ContextEnrichmentProcessor()->process(new LogEntry(LogLevel::Info, 'x', ['order' => 42]));

        self::assertSame(42, $entry->context['order'] ?? null);
        self::assertSame(gethostname() ?: 'unknown', $entry->context['hostname'] ?? null);
        self::assertSame(getmypid(), $entry->context['pid'] ?? null);
    }

    #[Test]
    public function bufferedLoggerFlushesAtOneHundredEntriesAndOnDestruction(): void
    {
        $exporter = new SpyExporter();
        $logger = new BufferedLogger(new StructuredLogger(LogLevel::Debug), $exporter);

        for ($i = 0; $i < 99; $i++) {
            $logger->info("entry {$i}");
        }
        $beforeThreshold = $exporter->exportedCount;
        $logger->info('entry 99');
        $atThreshold = $exporter->exportedCount;
        $logger->info('left in the buffer');
        unset($logger);

        self::assertSame([0, 100, 101], [$beforeThreshold, $atThreshold, $exporter->exportedCount]);
    }

    #[Test]
    public function healthDurationsAreRoundedToHundredthsOfAMillisecond(): void
    {
        $checker = new HealthChecker(new SteppingClock(step: 1_234_567));
        $checker->register('fast', static fn(): HealthResult => HealthResult::healthy());

        self::assertSame(1.23, $checker->run()->checks['fast']->durationMs);
        self::assertSame(0.0, HealthResult::healthy()->durationMs);
    }

    #[Test]
    public function failureMessagesNameWhatWasReturned(): void
    {
        $checker = new HealthChecker(new FrozenClock());
        // @phpstan-ignore argument.type (deliberately breaks the callable contract to test the runtime guard)
        $checker->register('odd', static fn(): string => 'yes');
        $written = [];
        $cache = new CacheCheck(
            static function (string $key, string $value, int $ttl) use (&$written): bool {
                $written = [$key, $value, $ttl];

                return true;
            },
            static fn(string $key): mixed => null,
            static fn(string $key): bool => true,
        );

        $cacheResult = $cache->check();

        self::assertSame('Check returned string instead of a HealthResult', $checker->run()->checks['odd']->message);
        self::assertSame('Cache GET returned null instead of the written value', $cacheResult->message);
        self::assertMatchesRegularExpression('/^__health_check_[0-9a-f]{8}$/', (string) ($written[0] ?? ''));
        self::assertSame(['ok', 10], [$written[1] ?? null, $written[2] ?? null]);
    }

    #[Test]
    public function nullHandlerCapturesOnlyWhenAsked(): void
    {
        $quiet = new NullHandler();
        $quiet->handle(new LogEntry(LogLevel::Info, 'x'));

        self::assertSame([], $quiet->captured());
    }

    #[Test]
    public function processorsRewriteOrDropEntriesAndTheClockStampsThem(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Debug, clock: new FrozenClock(startNanos: 1_700_000_000_250_000_000));
        $logger->addHandler($handler);
        $logger->addProcessor(new class implements LogProcessor {
            public function process(LogEntry $entry): ?LogEntry
            {
                return $entry->message === 'drop' ? null : new LogEntry($entry->level, $entry->message . '!', $entry->context, $entry->timestamp, $entry->traceId, $entry->spanId, $entry->channel);
            }
        });

        $logger->info('keep');
        $logger->info('drop');

        $captured = $handler->captured();
        self::assertSame(['keep!'], array_map(static fn(LogEntry $entry): string => $entry->message, $captured));
        self::assertEqualsWithDelta(1_700_000_000.25, $captured[0]->timestamp ?? 0.0, 1e-6);
    }

    private static function message(string $line): string
    {
        $decoded = $line === '' ? null : json_decode($line, true);

        return is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : '';
    }
}
