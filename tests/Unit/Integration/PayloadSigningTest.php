<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Observability\Configuration\QueueWorkerOptions;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Core\Tracing\SpanImpl;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Exception\ConfigurationException;
use KaririCode\Observability\Integration\PayloadSigner;
use KaririCode\Observability\Integration\QueueExporter;
use KaririCode\Observability\Integration\QueueWorker;
use KaririCode\Observability\Tests\Fixture\Exporter\SpyExporter;
use KaririCode\Observability\Tests\Fixture\Queue\InMemoryQueue;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * HMAC-signed queue payloads (ADR-017): the worker unserializes only
 * envelopes its own deployment signed.
 */
final class PayloadSigningTest extends TestCase
{
    private const string CHANNEL = 'observability.telemetry';

    private const string KEY = 'test-key-0123456789abcdef0123456789abcdef';

    #[Group('fail-closed')]
    #[Test]
    public function aSignedPayloadVerifiesAndAnAlteredOneDoesNot(): void
    {
        $signer = new PayloadSigner(self::KEY);
        $envelope = $signer->sign('payload');

        self::assertSame('payload', $signer->verify($envelope));
        self::assertNull($signer->verify(substr($envelope, 0, -1) . 'X'), 'Changed payload');
        self::assertNull($signer->verify('kc1.' . str_repeat('0', 64) . '.payload'), 'Forged MAC');
        self::assertNull(new PayloadSigner(strrev(self::KEY))->verify($envelope), 'Another deployment\'s key');
        self::assertNull($signer->verify('payload'), 'Unsigned');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aShortKeyIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8208);

        new PayloadSigner('too-short');
    }

    #[Group('fail-closed')]
    #[Test]
    public function theWorkerExportsSignedBatchesAndDropsEverythingElse(): void
    {
        $signer = new PayloadSigner(self::KEY);
        $queue = new InMemoryQueue();
        new QueueExporter(new SpyExporter(), $queue, signer: $signer)->export([$this->finishedSpan('signed')]);
        $queue->push(self::CHANNEL, serialize([$this->finishedSpan('unsigned')]));
        $delegate = new SpyExporter();

        $cycles = 0;
        new QueueWorker($delegate, $queue, new QueueWorkerOptions(signer: $signer), static function (int $milliseconds): void {})
            ->run(static function () use (&$cycles): bool {
                return $cycles++ >= 2;
            });

        $names = array_map(static fn(mixed $span): string => $span instanceof SpanImpl ? $span->name : '?', array_merge(...$delegate->batches));
        self::assertSame(['signed'], $names);
    }

    private function finishedSpan(string $name): SpanImpl
    {
        $span = new SpanImpl(new SpanContext('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7'), $name, SpanKind::Internal);
        $span->end();

        return $span;
    }

    #[Group('fail-closed')]
    #[Test]
    public function rotationAcceptsThePreviousKeyUntilItIsDropped(): void
    {
        $old = new PayloadSigner(self::KEY);
        $next = str_repeat('n', 32);
        $envelope = $old->sign('in flight');

        self::assertSame('in flight', new PayloadSigner($next, self::KEY)->verify($envelope), 'During the rotation');
        self::assertNull(new PayloadSigner($next)->verify($envelope), 'After the old key is dropped');
        self::assertStringStartsWith('kc1.' . hash_hmac('sha256', 'x', $next), new PayloadSigner($next, self::KEY)->sign('x'), 'Signing always uses the current key');
    }

    #[Group('fail-closed')]
    #[Test]
    public function everyAcceptedKeyMustBeLongEnough(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(8208);

        new PayloadSigner(self::KEY, 'short');
    }
}
