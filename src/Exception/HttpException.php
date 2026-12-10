<?php

declare(strict_types=1);

namespace Postino\Exception;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * The server answered with an error status (>= 400).
 */
abstract class HttpException extends RuntimeException implements PostinoException
{
    final public function __construct(
        private readonly RequestInterface $request,
        private readonly ResponseInterface $response,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf(
                '%s %s failed with status %d%s',
                $request->getMethod(),
                (string) $request->getUri(),
                $response->getStatusCode(),
                $response->getReasonPhrase() !== '' ? ' ' . $response->getReasonPhrase() : '',
            ),
            $response->getStatusCode(),
            $previous,
        );
    }

    /**
     * Builds a ClientException (4xx) or a ServerException (5xx and anything above).
     */
    public static function fromResponse(RequestInterface $request, ResponseInterface $response): self
    {
        return $response->getStatusCode() < 500
            ? new ClientException($request, $response)
            : new ServerException($request, $response);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }

    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }
}
