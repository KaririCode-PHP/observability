<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Redaction;

use KaririCode\Observability\Core\Exporter\OtlpJsonExporter;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Redaction\RedactionPass;
use KaririCode\Observability\Core\Redaction\Redactor;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Redactor::class)]
#[CoversClass(RedactionPass::class)]
#[CoversClass(RedactionProcessor::class)]
final class RedactorTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function namesOfSecrets(): iterable
    {
        foreach (['password', 'user_password', 'dbPassword', 'passwd', 'PWD', 'passphrase', 'client-secret', 'csrf_token', 'X-Api-Key', 'apiKey', 'Authorization', 'http.request.header.authorization', 'Set-Cookie', 'cookie', 'session_id', 'sessionId', 'private_key', 'credential', 'credentials', 'creditCard', 'card_number', 'cvv', 'ssn', 'cpf', 'cnpj', 'password_', 'auth', 'PIN', 'rg', '_pin_'] as $name) {
            yield $name => [$name];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('namesOfSecrets')]
    public function aValueIsMaskedByItsNameWhateverItHolds(string $name): void
    {
        $redactor = new Redactor();

        self::assertSame('[SECRET_REDACTED]', $redactor->attribute($name, 'plain'));
        self::assertSame('[SECRET_REDACTED]', $redactor->attribute($name, 1234));
        self::assertSame([$name => '[SECRET_REDACTED]'], $redactor->fields([$name => ['nested' => 'plain']]));
    }

    /** @return iterable<string, array{string}> */
    public static function harmlessNames(): iterable
    {
        foreach (['token_count', 'author', 'org', 'pinned', 'passwords_changed', 'order_id', 'url.path', 'shipping', 'secretary'] as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('harmlessNames')]
    public function aNameThatOnlyResemblesASecretKeepsItsValue(string $name): void
    {
        self::assertSame('plain', new Redactor()->attribute($name, 'plain'));
        self::assertSame(42, new Redactor()->attribute($name, 42));
    }

    /** @return iterable<string, array{string, string}> */
    public static function textsWithSecrets(): iterable
    {
        yield 'URL credentials' => ['pgsql://' . 'lab:hunter2@db.example.com/lab', 'pgsql://' . 'lab:[SECRET_REDACTED]@db.example.com/lab'];
        yield 'URL with a password and no user' => ['redis://:hunter2@cache:6379', 'redis://:[SECRET_REDACTED]@cache:6379'];
        yield 'DSN' => ['mysql:host=db;password=hunter2;dbname=lab', 'mysql:host=db;password=[SECRET_REDACTED];dbname=lab'];
        yield 'basic authorization' => ['Authorization: Basic aHVudGVyMg==', 'Authorization: [SECRET_REDACTED]'];
        yield 'bearer authorization' => ['Authorization: Bearer abc.def', 'Authorization: Bearer [TOKEN_REDACTED]'];
        yield 'cookie' => ["Cookie: sid=abc; theme=dark\r\nHost: x", "Cookie: [SECRET_REDACTED]\r\nHost: x"];
        yield 'set-cookie' => ['Set-Cookie: sid=abc; HttpOnly', 'Set-Cookie: [SECRET_REDACTED]'];
        yield 'JSON' => ['{"user":"ana","password":"hun \"t\" er2","n":1}', '{"user":"ana","password":"[SECRET_REDACTED]","n":1}'];
        yield 'JSON token' => ['{"access_token": "abc", "n": 1}', '{"access_token": "[SECRET_REDACTED]", "n": 1}'];
        yield 'single quotes' => ["passphrase = 'open sesame' done", "passphrase = '[SECRET_REDACTED]' done"];
        yield 'an unfinished quote' => ['pwd="hunter2', 'pwd="[SECRET_REDACTED]'];
        yield 'query string' => ['/reset?token=abc&step=2', '/reset?token=[SECRET_REDACTED]&step=2'];
        yield 'assignment' => ['api_key=' . 'abcdefgh1234', '[API_KEY_REDACTED]'];
        $fence = static fn(string $edge, string $type): string => str_repeat('-', 5) . "{$edge} {$type}PRIVATE KEY" . str_repeat('-', 5);
        yield 'private key' => ["key:\n{$fence('BEGIN', 'RSA ')}\nMIIE\n{$fence('END', 'RSA ')}\nend", "key:\n[PRIVATE_KEY_REDACTED]\nend"];
        yield 'a cut private key' => ["{$fence('BEGIN', '')}\nMIIE", '[PRIVATE_KEY_REDACTED]'];
        yield 'company number' => ['CNPJ 12.345.678/0001-90', 'CNPJ [CNPJ_REDACTED]'];
        yield 'card' => ['paid with 4111 1111 1111 1111', 'paid with [CARD_REDACTED]'];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('textsWithSecrets')]
    public function secretsInsideTextAreMaskedAndASecondPassChangesNothing(string $text, string $expected): void
    {
        $redactor = new Redactor();

        self::assertSame($expected, $redactor->text($text));
        self::assertSame($expected, $redactor->text($expected));
        self::assertSame($expected, $redactor->attribute('note', $text));
    }

    #[Test]
    public function proseThatOnlyMentionsATokenStays(): void
    {
        $text = 'Unexpected token: } at line 3 of https://example.com/a:b';

        self::assertSame($text, new Redactor()->text($text));
    }

    #[Group('fail-closed')]
    #[Test]
    public function nestedArraysAndPlainObjectsFollowTheSameRule(): void
    {
        $connection = new class {
            public string $dsn = 'sqlite::memory:';
            public string $password = 'hunter2';
            protected string $hidden = 'not public';
        };
        $harmless = (object) ['id' => 7];
        $failure = new \RuntimeException('down');
        $json = new class implements \JsonSerializable {
            public string $password = 'hunter2';

            #[\Override]
            public function jsonSerialize(): string
            {
                return 'own form';
            }
        };
        $date = new \DateTimeImmutable('2026-12-21');

        $fields = new Redactor()->fields(['db' => ['main' => $connection], 'item' => $harmless, 'exception' => $failure, 'own' => $json, 'at' => $date, 'level' => LogLevel::Info, 'none' => null, 'n' => 1.5]);

        self::assertSame(['main' => ['dsn' => 'sqlite::memory:', 'password' => '[SECRET_REDACTED]']], $fields['db']);
        self::assertSame($harmless, $fields['item']);
        self::assertSame($failure, $fields['exception']);
        self::assertSame($json, $fields['own']);
        self::assertSame($date, $fields['at']);
        self::assertSame(LogLevel::Info, $fields['level']);
        self::assertNull($fields['none']);
        self::assertSame(1.5, $fields['n']);
    }

    /** @return iterable<string, array{object, string}> */
    public static function collections(): iterable
    {
        $secrets = ['id' => 7, 'password' => 'hunter2', 'mail' => 'ana@example.com', 'deep' => new \ArrayObject(['token' => 'hunter2'])];
        $masked = '{"id":7,"password":"[SECRET_REDACTED]","mail":"[EMAIL_REDACTED]","deep":{"token":"[SECRET_REDACTED]"}}';

        yield 'ArrayObject' => [new \ArrayObject($secrets), $masked];
        yield 'ArrayIterator' => [new \ArrayIterator($secrets), $masked];
        yield 'RecursiveArrayIterator' => [new \RecursiveArrayIterator($secrets), $masked];
        yield 'a class that hides its elements from getArrayCopy()' => [
            new class ($secrets) extends \ArrayObject {
                public string $note = 'json_encode() does not write it';

                #[\Override]
                public function getArrayCopy(): array
                {
                    return [];
                }
            },
            $masked,
        ];
        yield 'an ArrayObject that shows its properties' => [
            new class (['id' => 7], \ArrayObject::STD_PROP_LIST) extends \ArrayObject {
                public string $password = 'hunter2';
            },
            '{"password":"[SECRET_REDACTED]"}',
        ];
        yield 'an ArrayObject around an object' => [
            new \ArrayObject(new class {
                public string $password = 'hunter2';
                protected string $host = 'hunter2';
            }),
            '{"password":"[SECRET_REDACTED]"}',
        ];
        yield 'SplFixedArray' => [\SplFixedArray::fromArray([7, ['password' => 'hunter2'], 'ana@example.com']), '[7,{"password":"[SECRET_REDACTED]"},"[EMAIL_REDACTED]"]'];
    }

    #[DataProvider('collections')]
    #[Group('fail-closed')]
    #[Test]
    public function theElementsOfACollectionFollowTheRuleOfNames(object $collection, string $expected): void
    {
        $fields = new Redactor()->fields(['v' => $collection]);

        self::assertSame('{"v":' . $expected . '}', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aCollectionCannotCarryTheObjectThatHoldsItOut(): void
    {
        $order = (object) ['id' => 7, 'token' => 'hunter2'];
        $order->items = new \ArrayObject([['order' => $order]]);

        self::assertEquals(
            ['order' => ['id' => 7, 'token' => '[SECRET_REDACTED]', 'items' => new \ArrayObject([['order' => '[CIRCULAR stdClass]']])]],
            new Redactor()->fields(['order' => $order]),
        );
        self::assertCount(1, $order->items, 'the collection of the caller is not changed');
    }

    /** @return iterable<string, array{object, object}> the same object with nothing to mask and with something */
    public static function objectsWithListKeys(): iterable
    {
        yield 'ArrayObject' => [new \ArrayObject(['a', 'b']), new \ArrayObject(['a', 'ana@example.com'])];
        yield 'ArrayIterator' => [new \ArrayIterator(['a', 'b']), new \ArrayIterator(['a', 'ana@example.com'])];
        yield 'stdClass' => [(object) ['a', 'b'], (object) ['a', 'ana@example.com']];
    }

    /** It was a JSON object, and a list once something was masked: a log store that fixes the type of a field refuses one of the two. */
    #[DataProvider('objectsWithListKeys')]
    #[Test]
    public function anObjectHasOneJsonShapeWhetherSomethingIsMaskedOrNot(object $harmless, object $personal): void
    {
        $fields = new Redactor()->fields(['harmless' => $harmless, 'personal' => $personal]);

        self::assertSame('{"harmless":{"0":"a","1":"b"},"personal":{"0":"a","1":"[EMAIL_REDACTED]"}}', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aCollectionWithNothingToMaskIsKept(): void
    {
        $fields = ['a' => new \ArrayObject(['id' => 7]), 'b' => new \ArrayIterator([1, 2]), 'c' => \SplFixedArray::fromArray([1])];

        self::assertSame($fields, new Redactor()->fields($fields));
    }

    #[Group('fail-closed')]
    #[Test]
    public function anArrayThatHoldsItselfStopsAtTheDepthLimit(): void
    {
        $node = [];
        $node['next'] = &$node;

        $written = json_encode(new Redactor()->fields(['node' => $node]), JSON_THROW_ON_ERROR);

        self::assertStringContainsString('[DEPTH_LIMIT]', $written);
        self::assertSame(32, substr_count($written, '"next"'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function objectsNestedTooDeepStopAtTheDepthLimit(): void
    {
        $node = (object) ['password' => 'hunter2'];
        foreach (range(1, 40) as $ignored) {
            $node = (object) ['next' => $node];
        }

        $written = json_encode(new Redactor()->fields(['node' => $node]), JSON_THROW_ON_ERROR);

        self::assertSame('{"node":' . str_repeat('{"next":', 32) . '"[DEPTH_LIMIT]"' . str_repeat('}', 33), $written);
    }

    /** An order whose items refer to the order: each path through it was another copy of the whole order. */
    #[Group('fail-closed')]
    #[Test]
    public function anObjectFoundAgainBelowItselfIsNamed(): void
    {
        $order = (object) ['id' => 7, 'token' => 'hunter2', 'items' => []];
        foreach (range(1, 50) as $number) {
            $order->items[] = (object) ['number' => $number, 'order' => $order];
        }

        $fields = new Redactor()->fields(['order' => $order]);

        self::assertSame(
            ['order' => [
                'id' => 7,
                'token' => '[SECRET_REDACTED]',
                'items' => array_map(static fn(int $number): array => ['number' => $number, 'order' => '[CIRCULAR stdClass]'], range(1, 50)),
            ]],
            $fields,
        );
        self::assertCount(50, $order->items, 'the order of the caller is not changed');
    }

    #[Group('fail-closed')]
    #[Test]
    public function objectsThatReferToManyOthersStopAtTheItemLimit(): void
    {
        $users = array_map(static fn(int $id): object => (object) ['id' => $id, 'password' => 'hunter2', 'friends' => []], range(1, 60));
        foreach ($users as $user) {
            foreach ($users as $other) {
                if ($user !== $other) {
                    $user->friends[] = $other;
                }
            }
        }

        $fields = new Redactor()->fields(['user' => $users[0]]);

        self::assertLessThan(10_100, count($fields, \COUNT_RECURSIVE));
        $written = json_encode($fields, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('[ITEM_LIMIT]', $written);
        self::assertStringNotContainsString('hunter2', $written);
    }

    /** Each level refers twice to the next one: read once, written 2^30 times. */
    #[Group('fail-closed')]
    #[Test]
    public function anObjectReadOnceCountsEachTimeItIsWritten(): void
    {
        $level = (object) ['end' => true];
        foreach (range(1, 30) as $ignored) {
            $level = (object) ['left' => $level, 'right' => $level];
        }

        $fields = new Redactor()->fields(['root' => $level]);

        self::assertLessThan(10_100, count($fields, \COUNT_RECURSIVE));
        self::assertStringContainsString('[ITEM_LIMIT]', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aSharedObjectIsReadOnceAndWrittenEverywhere(): void
    {
        $customer = new class {
            public static int $reads = 0;
            public string $email { get => 'ana' . ++self::$reads . '@example.com'; }
            public int $id = 7;
        };
        $plain = (object) ['id' => 1];

        $fields = new Redactor()->fields(['a' => $customer, 'b' => [$customer], 'c' => $plain, 'd' => $plain]);

        self::assertSame(['email' => '[EMAIL_REDACTED]', 'id' => 7], $fields['a']);
        self::assertSame([$fields['a']], $fields['b']);
        self::assertSame([$plain, $plain], [$fields['c'], $fields['d']]);
        self::assertSame(1, $customer::$reads);
    }

    #[Test]
    public function theItemsOfAllLevelsAreCountedTogether(): void
    {
        $list = range(1, 9_998);
        $redactor = new Redactor();

        self::assertSame(['a' => 1, 'list' => $list], $redactor->fields(['a' => 1, 'list' => $list]), 'ten thousand items are written');
        self::assertSame(
            ['a' => 1, 'list' => $list, 'cut' => '[ITEM_LIMIT]'],
            $redactor->fields(['a' => 1, 'list' => $list, 'cut' => 'x', 'dropped' => 'y']),
        );

        $shared = (object) ['list' => range(1, 4_997)];
        $whole = ['c' => 1, 'd' => 2, 'a' => $shared, 'b' => $shared];
        self::assertSame($whole, $redactor->fields($whole), 'ten thousand again, the shared object counted twice');
        self::assertSame(['a' => $shared, 'b' => $shared, 'c' => 1, 'd' => 2, 'e' => '[ITEM_LIMIT]'], $redactor->fields(['a' => $shared, 'b' => $shared, 'c' => 1, 'd' => 2, 'e' => 3]));
        self::assertSame(['a' => $shared, 'x' => [1, 2, 3], 'b' => '[ITEM_LIMIT]', 'c' => '[ITEM_LIMIT]'], $redactor->fields(['a' => $shared, 'x' => [1, 2, 3], 'b' => $shared, 'c' => 1, 'd' => 2]));
    }

    #[Group('fail-closed')]
    #[Test]
    public function anObjectThatCannotBeReadIsReplaced(): void
    {
        $order = new class {
            public string $customer { get => throw new \LogicException('password=hunter2'); }
        };

        self::assertSame(['order' => '[UNREADABLE class@anonymous]', 'id' => 7], new Redactor()->fields(['order' => $order, 'id' => 7]));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aTextThatAPatternCannotReadIsReplacedWhole(): void
    {
        $redactor = new Redactor(['/\bACCT-\d{6}\b/u' => '[ACCOUNT_REDACTED]']);

        self::assertSame('acct [ACCOUNT_REDACTED] ua=ok', $redactor->text('acct ACCT-123456 ua=ok'));
        self::assertSame('[REDACTION_FAILED]', $redactor->text("acct ACCT-123456 ua=\xB1"));
        self::assertSame(['note' => '[REDACTION_FAILED]', 'id' => 7], $redactor->fields(['note' => "ACCT-123456 \xB1", 'id' => 7]));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aNameThatCannotBeComparedCountsAsSensitive(): void
    {
        $limit = (string) ini_set('pcre.backtrack_limit', '1');

        try {
            self::assertSame('[SECRET_REDACTED]', new Redactor()->attribute('token_x_password', 'hunter2'));
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function theProcessorMasksTheContextAndKeepsTheRestOfTheEntry(): void
    {
        $entry = LogEntry::create(LogLevel::Error, 'login password=hunter2', ['password' => 'hunter2', 'ref' => 'ACCT-1', 'n' => 3]);
        $result = new RedactionProcessor(['/ACCT-\d/' => '[ACCOUNT_REDACTED]'])->process($entry);

        self::assertSame('login password=[SECRET_REDACTED]', $result->message);
        self::assertSame(['password' => '[SECRET_REDACTED]', 'ref' => '[ACCOUNT_REDACTED]', 'n' => 3], $result->context);
        self::assertSame([$entry->level, $entry->timestamp, $entry->channel], [$result->level, $result->timestamp, $result->channel]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function noSecretOfASpanReachesTheExporter(): void
    {
        $secret = 'hunter2' . bin2hex(random_bytes(8));
        $span = new Span(new SpanContext(traceId: str_repeat('a', 32), spanId: str_repeat('b', 16), parentSpanId: null, traceFlags: 1), 'connect', SpanKind::Client);
        $span->setAttribute('db.connection.password', $secret)
            ->setAttribute('http.request.header.authorization', 'Basic ' . $secret)
            ->setAttribute('url.full', 'https://' . "ana:{$secret}@api.example.com/v1")
            ->setAttribute('db.system', 'postgresql')
            ->setAttribute('retries', 2)
            ->addEvent('retry', ['cookie' => $secret, 'delay_ms' => 10])
            ->recordException(new \RuntimeException("refused: password={$secret}"))
            ->setStatus(SpanStatus::Error, "password={$secret}");
        $span->end();

        $payload = new OtlpJsonExporter('http://localhost/v1/traces')->encode([$span]);

        self::assertStringNotContainsString($secret, $payload);
        self::assertStringNotContainsString($secret, serialize($span));
        self::assertSame(['postgresql', 2], [$span->attributes['db.system'], $span->attributes['retries']]);
        self::assertSame(['cookie' => '[SECRET_REDACTED]', 'delay_ms' => 10], $span->events[0]['attributes']);
        self::assertSame('password=[SECRET_REDACTED]', $span->statusDescription);
    }
}
