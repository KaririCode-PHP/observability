<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** A PSR-18 client that keeps the request it was sent and answers with one response. */
final class RecordingClient implements ClientInterface
{
    public ?RequestInterface $sent = null;

    public function __construct(private readonly ResponseInterface $response) {}

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->sent = $request;

        return $this->response;
    }
}
