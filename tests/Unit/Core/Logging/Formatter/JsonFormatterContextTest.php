<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging\Formatter;

use KaririCode\Observability\Core\Logging\Formatter\JsonFormatter;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Redaction\RedactionPass;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Exception\ObCode;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonFormatter::class)]
#[CoversClass(RedactionPass::class)]
final class JsonFormatterContextTest extends TestCase
{
    /** An exception has no JSON form, so it was written as {}: its message and its place were lost. */
    #[Test]
    public function anExceptionIsWrittenWithWhatItSays(): void
    {
        $cause = new \LogicException('no such order', 404);
        $failure = new \RuntimeException('The order was not paid.', 7, $cause);

        $written = $this->context(['exception' => $failure])['exception'];

        self::assertIsArray($written);
        self::assertSame(['class', 'message', 'code', 'file', 'line', 'trace', 'previous'], array_keys($written));
        self::assertSame([\RuntimeException::class, 'The order was not paid.', 7, __FILE__], [$written['class'], $written['message'], $written['code'], $written['file']]);
        self::assertSame($failure->getLine(), $written['line']);
        self::assertIsArray($written['trace']);
        self::assertIsString($written['trace'][0]);
        self::assertStringEndsWith(self::class . '->' . __FUNCTION__, $written['trace'][0]);
        self::assertIsArray($written['previous']);
        self::assertSame([\LogicException::class, 'no such order', 404], [$written['previous']['class'], $written['previous']['message'], $written['previous']['code']]);
        self::assertArrayNotHasKey('previous', $written['previous']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theTextAndThePropertiesOfAnExceptionAreMaskedAndItsArgumentsLeftOut(): void
    {
        $fail = static fn(#[\SensitiveParameter] string $password): \Throwable => new class ("sign-in of ana@example.com failed: password={$password}") extends \RuntimeException {
            public string $token = 'hunter2';
            public string $contact = 'ana@example.com';
            public int $attempt = 3;
        };
        $entry = new RedactionProcessor()->process(LogEntry::create(LogLevel::Error, 'failed', ['exception' => $fail('hunter2')]));

        self::assertInstanceOf(\Throwable::class, $entry->context['exception'], 'a handler still gets the exception');
        $line = new JsonFormatter()->format($entry);

        self::assertStringNotContainsString('hunter2', $line);
        self::assertStringNotContainsString('ana@example.com', $line);
        self::assertStringContainsString('"token":"[SECRET_REDACTED]","contact":"[EMAIL_REDACTED]","attempt":3,"class":"RuntimeException@anonymous","message":"sign-in of [EMAIL_REDACTED] failed: password=[SECRET_REDACTED]"', $line);
        self::assertStringNotContainsString('\u0000', $line, 'the name of an anonymous class goes on with a null byte');
    }

    #[Test]
    #[Group('fail-closed')]
    public function yourOwnPatternsMaskTheTextOfAnExceptionToo(): void
    {
        $entry = LogEntry::create(LogLevel::Error, 'failed', ['exception' => new \RuntimeException('badge K-4711')]);

        self::assertStringContainsString('"message":"badge [BADGE]"', new JsonFormatter(['/\bK-\d{4}\b/' => '[BADGE]'])->format($entry));
    }

    #[Test]
    public function anEndlessRecursionDoesNotFillTheLog(): void
    {
        $recurse = static function (int $depth) use (&$recurse): \Throwable {
            self::assertInstanceOf(\Closure::class, $recurse);

            return $depth === 0 ? new \RuntimeException('deep') : $recurse($depth - 1);
        };

        $written = $this->context(['e' => $recurse(200)])['e'];

        self::assertIsArray($written);
        self::assertIsArray($written['trace']);
        self::assertCount(51, $written['trace']);
        self::assertIsString($written['trace'][50]);
        self::assertMatchesRegularExpression('/\A\.\.\. \d{3} more frames\z/', $written['trace'][50]);
    }

    /** @return iterable<string, array{mixed, string}> a value, and its JSON */
    public static function values(): iterable
    {
        $itself = (object) ['id' => 7];
        $itself->self = $itself;
        $returnsItself = new class implements \JsonSerializable {
            public int $id = 7;

            #[\Override]
            public function jsonSerialize(): static
            {
                return $this;
            }
        };

        yield 'an object that refers back to itself' => [$itself, '{"id":7,"self":"[CIRCULAR stdClass]"}'];
        yield 'an object without properties' => [new \stdClass(), '{}'];
        yield 'an empty array' => [[], '[]'];
        yield 'an object whose JSON form is the object' => [$returnsItself, '{"id":7}'];
        yield 'an enum with a value' => [ObCode::NegativeIncrement, '8221'];
        yield 'an enum without one' => [SpanKind::Client, '"Client"'];
        yield 'a resource' => [fopen('php://memory', 'r'), '"[resource (stream)]"'];
        yield 'a number that JSON has no form for' => [[INF, -INF, NAN, 1.5], '["INF","-INF","NAN",1.5]'];
        yield 'text with a secret, which is the work of RedactionProcessor' => ['password=hunter2', '"password=hunter2"'];
        yield 'a secret name, likewise' => [['password' => 'hunter2'], '{"password":"hunter2"}'];
        yield 'SplFixedArray' => [\SplFixedArray::fromArray([1, 2]), '[1,2]'];
    }

    /** All but the last ones kept the whole entry out of the log, because json_encode() throws for them. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('values')]
    public function everyValueHasAForm(mixed $value, string $json): void
    {
        $line = new JsonFormatter()->format(new LogEntry(level: LogLevel::Info, message: 'm', context: ['v' => $value]));

        self::assertStringEndsWith('"context":{"v":' . $json . '}}', $line);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<array-key, mixed> the context as the line has it
     */
    private function context(array $context): array
    {
        $line = json_decode(new JsonFormatter()->format(LogEntry::create(LogLevel::Error, 'm', $context)), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($line);
        self::assertIsArray($line['context']);

        return $line['context'];
    }
}
