<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Configuration\LogRate;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Core\Exporter\JsonExporter;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Logging\BufferedLogger;
use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Logging\Processor\SamplingProcessor;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Logging\WrittenEntry;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanOptions;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Integration\RateLimitedLogger;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// What BufferedLogger hands to its exporter is what the wrapped logger kept
// after its processors, never the message and context of the caller.

#[CoversClass(BufferedLogger::class)]
#[CoversClass(JsonExporter::class)]
#[CoversClass(JsonFormatter::class)]
#[CoversClass(RateLimitedLogger::class)]
#[CoversClass(StructuredLogger::class)]
#[CoversClass(WrittenEntry::class)]
final class BufferedLoggerExportTest extends TestCase
{
    /** @return iterable<string, array{\Closure(Logger): Logger}> */
    public static function delegates(): iterable
    {
        yield 'the logger' => [static fn(Logger $logger): Logger => $logger];
        yield 'a rate limited logger' => [static fn(Logger $logger): Logger => new RateLimitedLogger($logger)];
        yield 'another buffer' => [static fn(Logger $logger): Logger => new BufferedLogger($logger)];
        yield 'a logger of the application' => [self::foreign(...)];
        yield 'a rate limited logger of the application' => [static fn(Logger $logger): Logger => new RateLimitedLogger(self::foreign($logger))];
    }

    /** @param \Closure(Logger): Logger $wrap */
    #[Test]
    #[DataProvider('delegates')]
    #[Group('fail-closed')]
    public function noSecretOfAnEntryReachesTheExporter(\Closure $wrap): void
    {
        $logger = new StructuredLogger(channel: 'orders');
        $logger->addProcessor(new RedactionProcessor());
        $exporter = new SpyExporter();
        $buffered = new BufferedLogger($wrap($logger), $exporter);

        $buffered->info('login password=hunter2', ['password' => 'hunter2', 'nested' => ['api_key' => 'hunter2'], 'id' => 7]);
        $buffered->emergency('token=hunter2', ['authorization' => 'hunter2']);

        $entries = $this->entries($exporter);
        self::assertCount(2, $entries);
        self::assertStringNotContainsString('hunter2', serialize($entries));
        self::assertSame(['password' => '[SECRET_REDACTED]', 'nested' => ['api_key' => '[SECRET_REDACTED]'], 'id' => 7], $entries[0]->context);
        self::assertSame([LogLevel::Info, LogLevel::Emergency], [$entries[0]->level, $entries[1]->level]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatAProcessorDropsIsNotExported(): void
    {
        $logger = new StructuredLogger(clock: new FrozenClock());
        $logger->addProcessor(new SamplingProcessor(maxPerSecond: 1.0, clock: new FrozenClock()));
        $logger->addProcessor(new RedactionProcessor());
        $exporter = new SpyExporter();
        $buffered = new BufferedLogger($logger, $exporter);

        $buffered->info('retry');
        $buffered->info('retry');
        $buffered->flush();

        self::assertCount(1, $this->entries($exporter));

        $buffered->flush();
        self::assertSame(1, $exporter->exportCalls, 'an empty buffer is not exported');
    }

    #[Test]
    public function entriesBelowTheMinimumLevelOrOverTheRateAreNotExported(): void
    {
        $exporter = new SpyExporter();
        $rate = new LogRate(perSecond: 1.0, burst: 1.0);
        $limited = new RateLimitedLogger(new StructuredLogger(LogLevel::Info), rate: $rate, clock: new FrozenClock());
        $buffered = new BufferedLogger($limited, $exporter);

        $buffered->info('first');
        $buffered->info('over the rate');
        $buffered->error('always passes');
        $buffered->flush();

        self::assertSame(['first', 'always passes'], array_map(static fn(LogEntry $entry): string => $entry->message, $this->entries($exporter)));

        $strict = new SpyExporter();
        new BufferedLogger(new StructuredLogger(LogLevel::Error), $strict)->info('below the level');

        self::assertSame(0, $strict->exportedCount);
    }

    #[Test]
    public function theExportedEntryIsTheOneTheHandlersReceived(): void
    {
        $tracer = new Tracer();
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(tracer: $tracer, channel: 'orders');
        $logger->addProcessor(new ContextEnrichmentProcessor());
        $logger->addHandler($handler);
        $exporter = new SpyExporter();
        $buffered = new BufferedLogger($logger, $exporter);

        $span = $tracer->startSpan('checkout');
        $buffered->info('Order placed', ['order_id' => 42]);
        $span->end();
        $buffered->flush();

        self::assertSame($handler->captured(), $this->entries($exporter));
        self::assertSame(['orders', $span->traceId], [$this->entries($exporter)[0]->channel, $this->entries($exporter)[0]->traceId]);
    }

    #[Test]
    public function aFailingExporterReachesNeitherTheCallNorTheDestructor(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger();
        $logger->addHandler($handler);
        $exporter = new SpyExporter(throws: true);
        $buffered = new BufferedLogger($logger, $exporter, batchSize: 2);

        $buffered->info('one');
        $buffered->info('two');
        self::assertSame(1, $exporter->exportCalls);

        $buffered->info('three');
        self::assertSame(1, $exporter->exportCalls, 'the lost batch is not sent again');

        $buffered->flush();
        $buffered->info('four');
        unset($buffered);

        self::assertSame(3, $exporter->exportCalls);
        self::assertCount(4, $handler->captured());
    }

    #[Test]
    public function jsonExporterWritesAnEntryAsTheFormatterDoes(): void
    {
        $file = sys_get_temp_dir() . '/entries-' . bin2hex(random_bytes(8)) . '.ndjson';
        $entry = new LogEntry(level: LogLevel::Warning, message: 'Payment retried', context: ['attempt' => 2], timestamp: 0.0, channel: 'orders');

        try {
            $context = new SpanContext(traceId: str_repeat('a', 32), spanId: str_repeat('b', 16), parentSpanId: str_repeat('c', 16));
            $span = new Span($context, 'db.query', SpanKind::Client, new SpanOptions(clock: new FrozenClock(startNanos: 5)));
            $span->setAttribute('db.system', 'mysql')->addEvent('retry', ['n' => 1]);
            $span->end();
            $exporter = new JsonExporter($file);
            self::assertTrue($exporter->export([$entry, $span, ['n' => 1]]));
            $exporter->shutdown();

            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            self::assertCount(3, $lines);
            self::assertSame(new JsonFormatter()->format($entry), $lines[0]);
            self::assertStringContainsString('"level":"Warning"', $lines[0]);
            self::assertSame(
                '{"trace_id":"' . str_repeat('a', 32) . '","span_id":"' . str_repeat('b', 16) . '","parent_id":"' . str_repeat('c', 16)
                    . '","name":"db.query","kind":"Client","status":"Unset","start_ns":5,"end_ns":5,"duration_ns":0'
                    . ',"attributes":{"db.system":"mysql"},"events":[{"name":"retry","timestamp":5,"attributes":{"n":1}}]}',
                $lines[1],
            );
            self::assertSame('{"n":1}', $lines[2]);
        } finally {
            @unlink($file);
        }
    }

    /** The byte can come from a header or a path of the request: it must not keep an entry out of the log. */
    #[Test]
    #[Group('fail-closed')]
    public function anInvalidByteLosesNoEntryAndNoSpan(): void
    {
        $span = new Span(new SpanContext(traceId: str_repeat('a', 32), spanId: str_repeat('b', 16)), 'db.query', SpanKind::Client);
        $span->setAttribute('url.path', "/caf\xE9");
        $entry = new LogEntry(level: LogLevel::Warning, message: "path /caf\xE9", context: ["na\xE9me" => "caf\xE9"]);

        $lines = $this->exported([['first'], $entry, $span, ["caf\xE9"], ['last']]);

        self::assertCount(5, $lines);
        self::assertStringContainsString('"message":"path /caf\ufffd"', json_encode(json_decode($lines[1]), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        self::assertStringContainsString('{"na\ufffdme":"caf\ufffd"}', json_encode(json_decode($lines[1]), JSON_THROW_ON_ERROR));
        self::assertStringContainsString('/caf\ufffd', $lines[2]);
        self::assertSame('["caf\ufffd"]', $lines[3]);
        self::assertSame('["last"]', $lines[4]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anItemWithoutAJsonFormLeavesAMarkerAndTheOthersAreWritten(): void
    {
        $broken = new class implements \JsonSerializable {
            #[\Override]
            public function jsonSerialize(): never
            {
                throw new \LogicException('password=hunter2');
            }
        };

        $lines = $this->exported([['n' => 1], new LogEntry(level: LogLevel::Info, message: 'broken', context: ['own' => $broken], timestamp: 0.0), INF, ['n' => 2]]);

        self::assertSame([
            '{"n":1}',
            '{"@timestamp":"1970-01-01T00:00:00.000000Z","level":"Info","message":"broken","channel":"app","context":{"own":"[UNREADABLE JsonSerializable@anonymous]"}}',
            '{"export_error":"JsonException","item":"float"}',
            '{"n":2}',
        ], $lines);
    }

    /**
     * @param list<mixed> $items
     *
     * @return list<string> the lines that JsonExporter writes for them
     */
    private function exported(array $items): array
    {
        $file = sys_get_temp_dir() . '/items-' . bin2hex(random_bytes(8)) . '.ndjson';

        try {
            $exporter = new JsonExporter($file);
            self::assertTrue($exporter->export($items));
            $exporter->shutdown();

            return file($file, FILE_IGNORE_NEW_LINES) ?: [];
        } finally {
            @unlink($file);
        }
    }

    /** A Logger the library does not know: it says nothing about the entry it wrote. */
    private static function foreign(Logger $logger): Logger
    {
        return new class ($logger) implements Logger {
            public function __construct(private readonly Logger $logger) {}

            #[\Override]
            public function log(LogLevel $level, string $message, array $context = []): void
            {
                $this->logger->log(level: $level, message: $message, context: $context);
            }

            #[\Override]
            public function emergency(string $message, array $context = []): void
            {
                $this->logger->emergency($message, $context);
            }

            #[\Override]
            public function alert(string $message, array $context = []): void
            {
                $this->logger->alert($message, $context);
            }

            #[\Override]
            public function critical(string $message, array $context = []): void
            {
                $this->logger->critical($message, $context);
            }

            #[\Override]
            public function error(string $message, array $context = []): void
            {
                $this->logger->error($message, $context);
            }

            #[\Override]
            public function warning(string $message, array $context = []): void
            {
                $this->logger->warning($message, $context);
            }

            #[\Override]
            public function notice(string $message, array $context = []): void
            {
                $this->logger->notice($message, $context);
            }

            #[\Override]
            public function info(string $message, array $context = []): void
            {
                $this->logger->info($message, $context);
            }

            #[\Override]
            public function debug(string $message, array $context = []): void
            {
                $this->logger->debug($message, $context);
            }
        };
    }

    /** @return list<LogEntry> */
    private function entries(SpyExporter $exporter): array
    {
        $entries = [];
        foreach (array_merge(...$exporter->batches) as $item) {
            self::assertInstanceOf(LogEntry::class, $item);
            $entries[] = $item;
        }

        return $entries;
    }

    /** @return iterable<string, array{object, \Closure(): mixed, string}> an object, what the application does with it after the log call, and what it was */
    public static function objectsThatChange(): iterable
    {
        $line = (object) ['n' => 1];
        $order = (object) ['status' => 'paid'];
        yield 'a plain object' => [$order, static fn(): string => $order->status = 'password=hunter2', '{"status":"paid"}'];
        yield 'an object inside an array inside an object' => [(object) ['lines' => [$line]], static fn(): int => $line->n = 2, '{"lines":[{"n":1}]}'];

        $list = new \ArrayObject(['a']);
        $empty = new \ArrayObject();
        $date = new \DateTime('2026-12-28 12:00:00 UTC');
        $own = new class implements \JsonSerializable {
            public int $n = 1;

            #[\Override]
            public function jsonSerialize(): object
            {
                return (object) ['own' => $this->n];
            }
        };
        yield 'a collection' => [$list, static fn() => $list->append('b'), '{"0":"a"}'];
        yield 'an empty collection' => [$empty, static fn() => $empty->append('b'), '{}'];
        yield 'a date' => [$date, static fn(): \DateTime => $date->modify('+1 day'), '{"date":"2026-12-28 12:00:00.000000","timezone_type":3,"timezone":"UTC"}'];
        yield 'an object with a form of its own' => [$own, static fn(): int => $own->n = 2, '{"own":1}'];
    }

    #[DataProvider('objectsThatChange')]
    #[Test]
    #[Group('fail-closed')]
    public function anObjectThatChangesBeforeTheExportChangesNothingInTheEntry(object $object, \Closure $change, string $was): void
    {
        $exporter = new SpyExporter();
        $logger = new StructuredLogger();
        $logger->addProcessor(new RedactionProcessor());
        $buffered = new BufferedLogger($logger, $exporter);

        $buffered->info('Order placed', ['object' => $object]);
        $change();
        $buffered->flush();

        $entry = $exporter->batches[0][0];
        self::assertInstanceOf(LogEntry::class, $entry);
        self::assertSame('{"object":' . $was . '}', json_encode($entry->context, JSON_THROW_ON_ERROR));
    }
}
