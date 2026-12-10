<?php

declare(strict_types=1);

namespace Postino\Codec;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Turns an error response (status >= 400) into the exception thrown by the client method.
 *
 * Set one for every client (ClientFactory constructor), for one client (ClientFactory::create()
 * or #[HttpClient(errorDecoder: ...)]). Methods returning ResponseInterface never call it.
 */
interface ErrorDecoder
{
    /**
     * @param string $method the client method, as "Interface::method"
     */
    public function decode(string $method, RequestInterface $request, ResponseInterface $response): Throwable;
}
