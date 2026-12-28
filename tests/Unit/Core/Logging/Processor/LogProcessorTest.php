<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging\Processor;

use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Logging\Processor\ContextEnrichmentProcessor;
use KaririCode\Observability\Core\Logging\Processor\FingerprintProcessor;
use KaririCode\Observability\Core\Logging\Processor\RedactionProcessor;
use KaririCode\Observability\Core\Logging\Processor\SamplingProcessor;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use KaririCode\Observability\ValueObject\RequestId;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogProcessorTest extends TestCase
{
    // ── ContextEnrichmentProcessor ───────────────────────────────────────

    #[Test]
    public function contextEnrichmentAddsHostnameAndPid(): void
    {
        $processor = new ContextEnrichmentProcessor();
        $entry = LogEntry::create(LogLevel::Info, 'test');
        $result = $processor->process($entry);

        $this->assertArrayHasKey('hostname', $result->context);
        $this->assertArrayHasKey('pid', $result->context);
        $this->assertIsInt($result->context['pid']);
    }

    #[Test]
    public function contextEnrichmentInjectsTraceFromStorage(): void
    {
        $storage = new FiberContextStorage();
        $storage->store(SpanContext::class, new SpanContext(str_repeat('ab', 16), str_repeat('cd', 8)));
        $storage->store(RequestId::class, RequestId::fromHeader('req-42') ?? RequestId::generate());

        $processor = new ContextEnrichmentProcessor($storage);
        $entry = LogEntry::create(LogLevel::Info, 'test');
        $result = $processor->process($entry);

        $this->assertSame(str_repeat('ab', 16), $result->traceId);
        $this->assertSame(str_repeat('cd', 8), $result->spanId);
        $this->assertSame('req-42', $result->context['request_id'] ?? null);
    }

    #[Test]
    public function contextEnrichmentNeverWritesThroughTheReferencesOfTheCaller(): void
    {
        $storage = new FiberContextStorage();
        $storage->store(RequestId::class, RequestId::fromHeader('req-42') ?? RequestId::generate());
        $caller = ['request_id' => 'mine'];

        $result = new ContextEnrichmentProcessor($storage)->process(LogEntry::create(LogLevel::Info, 'test', ['request_id' => &$caller['request_id']]));

        self::assertSame('req-42', $result->context['request_id']);
        self::assertSame('mine', implode('', $caller));
    }

    #[Test]
    public function contextEnrichmentPreservesExistingTraceIds(): void
    {
        $storage = new FiberContextStorage();
        $storage->store(SpanContext::class, new SpanContext(str_repeat('ab', 16), str_repeat('cd', 8)));

        $processor = new ContextEnrichmentProcessor($storage);
        $entry = new LogEntry(LogLevel::Info, 'test', traceId: 'existing-trace', spanId: 'existing-span');
        $result = $processor->process($entry);

        $this->assertSame('existing-trace', $result->traceId);
        $this->assertSame('existing-span', $result->spanId);

    }

    // ── SamplingProcessor ────────────────────────────────────────────────

    #[Test]
    public function samplingProcessorAlwaysPassesHighSeverity(): void
    {
        $processor = new SamplingProcessor(maxPerSecond: 0.001);
        $entry = LogEntry::create(LogLevel::Error, 'critical failure');

        for ($i = 0; $i < 100; $i++) {
            $this->assertNotNull($processor->process($entry));
        }
    }

    #[Test]
    public function samplingProcessorPassesFirstLowSeverity(): void
    {
        $processor = new SamplingProcessor(maxPerSecond: 1.0);
        $entry = LogEntry::create(LogLevel::Debug, 'debug msg');

        $result = $processor->process($entry);

        $this->assertNotNull($result);
    }

    // ── RedactionProcessor ───────────────────────────────────────────────

    #[Group('fail-closed')]
    #[Test]
    public function redactionMasksEmail(): void
    {
        $processor = new RedactionProcessor();
        $entry = LogEntry::create(LogLevel::Info, 'User email is alice@example.com');
        $result = $processor->process($entry);

        $this->assertStringNotContainsString('alice@example.com', $result->message);
        $this->assertStringContainsString('[EMAIL_REDACTED]', $result->message);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionMasksCpf(): void
    {
        $processor = new RedactionProcessor();
        $entry = LogEntry::create(LogLevel::Info, 'CPF: 123.456.789-00');
        $result = $processor->process($entry);

        $this->assertStringContainsString('[CPF_REDACTED]', $result->message);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionMasksBearerToken(): void
    {
        $processor = new RedactionProcessor();
        $entry = LogEntry::create(LogLevel::Info, 'Auth: Bearer eyJhbGciOiJIUzI1NiJ9.test');
        $result = $processor->process($entry);

        $this->assertStringContainsString('[TOKEN_REDACTED]', $result->message);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionMasksContextValues(): void
    {
        $processor = new RedactionProcessor();
        $entry = LogEntry::create(LogLevel::Info, 'request', ['email' => 'bob@test.org']);
        $result = $processor->process($entry);

        $this->assertSame('[EMAIL_REDACTED]', $result->context['email']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionCustomPatterns(): void
    {
        $processor = new RedactionProcessor(['/\bSSN-\d{3}-\d{2}-\d{4}\b/' => '[SSN_REDACTED]']);
        $entry = LogEntry::create(LogLevel::Info, 'SSN-123-45-6789');
        $result = $processor->process($entry);

        $this->assertStringContainsString('[SSN_REDACTED]', $result->message);
    }

    // ── FingerprintProcessor ─────────────────────────────────────────────

    #[Test]
    public function fingerprintAddsFingerprint(): void
    {
        $processor = new FingerprintProcessor();
        $entry = LogEntry::create(LogLevel::Error, 'Failed to process order 12345');
        $result = $processor->process($entry);

        $this->assertArrayHasKey('log.fingerprint', $result->context);
        $fingerprint = $result->context['log.fingerprint'];
        $this->assertIsString($fingerprint);
        $this->assertSame(32, strlen($fingerprint));
    }

    #[Test]
    public function fingerprintIsDeterministic(): void
    {
        $processor = new FingerprintProcessor();
        $a = $processor->process(LogEntry::create(LogLevel::Error, 'Order 111 failed'));
        $b = $processor->process(LogEntry::create(LogLevel::Error, 'Order 222 failed'));

        // Numbers stripped → same fingerprint
        $this->assertSame($a->context['log.fingerprint'], $b->context['log.fingerprint']);
    }

    #[Test]
    public function fingerprintDiffersForDifferentMessages(): void
    {
        $processor = new FingerprintProcessor();
        $a = $processor->process(LogEntry::create(LogLevel::Error, 'Order failed'));
        $b = $processor->process(LogEntry::create(LogLevel::Error, 'Payment failed'));

        $this->assertNotSame($a->context['log.fingerprint'], $b->context['log.fingerprint']);
    }
}
