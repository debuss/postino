<?php

declare(strict_types=1);

namespace Postino\Tests\Support;

use LogicException;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 client that records requests and returns queued responses. No network.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    private array $requests = [];

    /**
     * @param array<string, string> $headers
     */
    public function queue(int $status = 200, string $body = '', array $headers = []): self
    {
        if ($body !== '' && !isset($headers['Content-Type'])) {
            $headers['Content-Type'] = 'application/json';
        }
        $this->queue[] = new Response($status, $headers, $body);

        return $this;
    }

    /**
     * @param array<mixed>|bool|float|int|string|null $data
     */
    public function queueJson(array|bool|float|int|string|null $data, int $status = 200): self
    {
        return $this->queue($status, json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->queue) ?? new Response(200);
    }

    public function lastRequest(): RequestInterface
    {
        return $this->requests[array_key_last($this->requests) ?? throw new LogicException('No request was sent.')];
    }

    /**
     * @return list<RequestInterface>
     */
    public function requests(): array
    {
        return $this->requests;
    }
}
