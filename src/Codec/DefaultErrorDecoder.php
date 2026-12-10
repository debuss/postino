<?php

declare(strict_types=1);

namespace Postino\Codec;

use Postino\Exception\HttpException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A ClientException for a 4xx status, a ServerException otherwise.
 *
 * Delegate to it from your own decoder for the statuses you do not handle:
 * `return $status === 404 ? new NotFound() : (new DefaultErrorDecoder())->decode(...)`.
 */
final readonly class DefaultErrorDecoder implements ErrorDecoder
{
    public function decode(string $method, RequestInterface $request, ResponseInterface $response): HttpException
    {
        return HttpException::fromResponse($request, $response);
    }
}
