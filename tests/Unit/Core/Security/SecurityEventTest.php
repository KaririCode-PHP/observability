<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Security;

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Observability\Core\FiberContextStorage;
use KaririCode\Observability\Core\Logging\Handler\NullHandler;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Middleware\RequestIdMiddleware;
use KaririCode\Observability\Core\Security\SecurityEvent;
use KaririCode\Observability\Core\Security\SecurityEventRecorder;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Exception\InvalidSecurityEventException;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Security events in the OWASP Logging Vocabulary (ADR-018).
 */
final class SecurityEventTest extends TestCase
{
    #[Test]
    public function namedEventsFollowTheVocabularyNamesAndLevels(): void
    {
        $events = [
            SecurityEvent::authnLoginSuccess('joebob1'),
            SecurityEvent::authnLoginFail('joebob1'),
            SecurityEvent::authnLoginLock('joebob1', 'maxretries'),
            SecurityEvent::authzFail('joebob1', 'orders/42'),
            SecurityEvent::excessRateLimitExceeded('app.api', 100000),
        ];

        self::assertSame(
            ['authn_login_success:joebob1', 'authn_login_fail:joebob1', 'authn_login_lock:joebob1,maxretries', 'authz_fail:joebob1,orders/42', 'excess_rate_limit_exceeded:app.api,100000'],
            array_map(static fn(SecurityEvent $event): string => $event->vocabulary(), $events),
        );
        self::assertSame(
            [LogLevel::Info, LogLevel::Warning, LogLevel::Warning, LogLevel::Critical, LogLevel::Warning],
            array_map(static fn(SecurityEvent $event): LogLevel => $event->level, $events),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function argumentsCannotInjectSeparatorsOrLines(): void
    {
        $event = SecurityEvent::authnLoginFail("eve,admin:x\nlevel=critical" . str_repeat('a', 200));

        self::assertSame('authn_login_fail:' . 'eve_admin_x_level=critical' . str_repeat('a', 102), $event->vocabulary());
        self::assertSame(['input_validation_fail', 'input_validation_fail:zip,date_of_birth,joebob1'], [
            'input_validation_fail',
            new SecurityEvent('input_validation_fail', LogLevel::Warning, 'Submitted data failed validation', 'zip', 'date_of_birth', 'joebob1')->vocabulary(),
        ]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function anInvalidTypeIsRejected(): void
    {
        $this->expectException(InvalidSecurityEventException::class);
        $this->expectExceptionCode(8216);

        new SecurityEvent('Login Failed', LogLevel::Warning, 'User login failed');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTypeWithALineBreakIsRejected(): void
    {
        $this->expectException(InvalidSecurityEventException::class);

        new SecurityEvent("authn_login_fail\n", LogLevel::Warning, 'User login failed');
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyControlCharacterAndSeparatorOfAnArgumentIsReplaced(): void
    {
        $hostile = ':,' . implode('', array_map(chr(...), [...range(0, 31), 127]));
        $event = new SecurityEvent('input_validation_fail', LogLevel::Warning, 'Submitted data failed validation', $hostile, "bad\xFFbytes", 'last');

        self::assertSame('input_validation_fail:' . str_repeat('_', 35) . ',,last', $event->vocabulary());
        self::assertSame([str_repeat('_', 35), '', 'last'], $event->arguments);
    }

    #[Test]
    public function theRecorderLogsTheVocabularyStringAndCountsTheEvent(): void
    {
        $handler = new NullHandler(capture: true);
        $logger = new StructuredLogger(LogLevel::Info, channel: 'security');
        $logger->addHandler($handler);
        $metrics = new MetricRegistry();

        new SecurityEventRecorder($logger, $metrics)->record(SecurityEvent::authzFail('joebob1', 'orders/42'));

        $entry = $handler->captured()[0] ?? self::fail('One entry expected');
        self::assertSame(['security', LogLevel::Critical, 'authz_fail:joebob1,orders/42'], [$entry->channel, $entry->level, $entry->context['event'] ?? null]);
        $counter = array_values($metrics->collect()->counters)[0] ?? self::fail('One counter expected');
        self::assertSame(['security_events_total', ['event' => 'authz_fail'], 1.0], [$counter->name, $counter->labels, $counter->value()]);
    }

    #[Test]
    public function theProviderRecordsOnAnUnlimitedSecurityChannel(): void
    {
        $provider = new ObservabilityServiceProvider(['logging' => ['level' => 'Error', 'rate_limit' => 0.001, 'stream' => 'php://memory']]);

        $provider->securityEventRecorderFactory()->record(SecurityEvent::authnLoginSuccess('joebob1'));

        $counter = array_values($provider->metricCollectorFactory()->collect()->counters)[0] ?? self::fail('One counter expected');
        self::assertSame(1.0, $counter->value(), 'Info is recorded even with logging.level = Error');
    }

    #[Test]
    public function thePackageReportsItsOwnRefusalsWhenARecorderIsGiven(): void
    {
        $metrics = new MetricRegistry();
        $recorder = new SecurityEventRecorder(new StructuredLogger(LogLevel::Info, channel: 'security'), $metrics);
        $http = new HttpFactory();
        $handler = new class ($http) implements RequestHandlerInterface {
            public function __construct(private HttpFactory $http) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->http->createResponse(200);
            }
        };
        $middleware = new RequestIdMiddleware(new FiberContextStorage(), securityEvents: $recorder);

        $middleware->process($http->createServerRequest('GET', '/')->withHeader('X-Request-ID', 'bad id!'), $handler);
        $middleware->process($http->createServerRequest('GET', '/')->withHeader('X-Request-ID', 'good-id'), $handler);
        $middleware->process($http->createServerRequest('GET', '/'), $handler);

        $counter = array_values($metrics->collect()->counters)[0] ?? self::fail('One counter expected');
        self::assertSame([['event' => 'input_validation_fail'], 1.0], [$counter->labels, $counter->value()], 'Only the malformed header is an event');
    }
}
