<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Configured;

use Postino\Codec\DefaultErrorDecoder;
use Postino\Codec\ErrorDecoder;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * A 404 becomes an ItemNotFound, naming the client method; the other statuses are left to the default decoder.
 */
final class NotFoundErrorDecoder implements ErrorDecoder
{
    public function __construct(
        private readonly string $prefix = 'Not found',
    ) {}

    public function decode(string $method, RequestInterface $request, ResponseInterface $response): Throwable
    {
        return $response->getStatusCode() === 404
            ? new ItemNotFound(sprintf('%s: %s %s', $this->prefix, $method, $request->getUri()->getPath()))
            : (new DefaultErrorDecoder())->decode($method, $request, $response);
    }
}
