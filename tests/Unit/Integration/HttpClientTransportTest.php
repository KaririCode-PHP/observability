<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Integration;

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Observability\Integration\HttpClientTransport;
use KaririCode\Observability\Tests\Fixture\Http\RecordingClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(HttpClientTransport::class)]
final class HttpClientTransportTest extends TestCase
{
    #[Test]
    public function itPostsThePayloadWithTheHeaders(): void
    {
        $client = self::client(204);
        $factory = new HttpFactory();

        $delivered = new HttpClientTransport($client, $factory, $factory)('https://otel.internal:4318/v1/traces', '{"resourceSpans":[]}', ['Content-Type' => 'application/json', 'x-api-key' => 'k1'], 2_000);

        $sent = $client->sent;
        self::assertTrue($delivered);
        self::assertNotNull($sent);
        self::assertSame('POST', $sent->getMethod());
        self::assertSame('https://otel.internal:4318/v1/traces', (string) $sent->getUri());
        self::assertSame('{"resourceSpans":[]}', (string) $sent->getBody());
        self::assertSame('application/json', $sent->getHeaderLine('Content-Type'));
        self::assertSame('k1', $sent->getHeaderLine('x-api-key'));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function statuses(): iterable
    {
        yield '200' => [200, true];
        yield '299' => [299, true];
        yield '199' => [199, false];
        yield '300' => [300, false];
        yield '300 redirect' => [302, false];
        yield '400' => [400, false];
        yield '503' => [503, false];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function onlyA2xxAnswerCountsAsDelivered(int $status, bool $delivered): void
    {
        $factory = new HttpFactory();

        self::assertSame($delivered, new HttpClientTransport(self::client($status), $factory, $factory)('https://otel.internal/v1/traces', '{}', [], 1_000));
    }

    #[Test]
    public function aClientExceptionIsAFailedDelivery(): void
    {
        $factory = new HttpFactory();
        $client = new class implements ClientInterface {
            #[\Override]
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('connection refused') extends \RuntimeException implements ClientExceptionInterface {};
            }
        };

        self::assertFalse(new HttpClientTransport($client, $factory, $factory)('https://otel.internal/v1/traces', '{}', [], 1_000));
    }

    private static function client(int $status): RecordingClient
    {
        return new RecordingClient(new HttpFactory()->createResponse($status));
    }
}
