<?php

declare(strict_types=1);

namespace Postino\Runtime;

use Postino\Codec\DefaultErrorDecoder;
use Postino\Codec\ErrorDecoder;
use Postino\Codec\ResponseDecoder;
use Postino\Exception\DecodingFailed;
use Postino\Exception\HttpException;
use Postino\Exception\InvalidArgument;
use Postino\Metadata\ClientMetadata;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Runs a client method call: builds the request, sends it, checks the status, decodes.
 *
 * One instance per client; generated classes delegate every method to invoke().
 *
 * @internal
 */
final readonly class Invoker
{
    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers factory headers (lowest precedence)
     */
    public function __construct(
        private ClientMetadata $metadata,
        private string $baseUrl,
        array $headers,
        private RequestBuilder $requestBuilder,
        private ClientInterface $httpClient,
        private ResponseDecoder $decoder,
        private ErrorDecoder $errorDecoder = new DefaultErrorDecoder(),
    ) {
        // Later entries win (see RequestBuilder::build()).
        $this->headers = array_merge($headers, $metadata->headers);
    }

    /**
     * @param array<int, mixed> $args the call arguments, by position
     *
     * @throws HttpException             status >= 400 (unless the method returns ResponseInterface), or
     *                                   the exception of the ErrorDecoder
     * @throws DecodingFailed            the body does not match the return type, or a never method succeeded
     * @throws InvalidArgument           an argument cannot be put in the request
     * @throws ClientExceptionInterface  transport error from the PSR-18 client
     */
    public function invoke(string $method, array $args): mixed
    {
        $metadata = $this->metadata->method($method);
        $request = $this->requestBuilder->build($metadata, $args, $this->baseUrl, $this->headers);
        $response = $this->httpClient->sendRequest($request);

        if ($metadata->returnType === ResponseInterface::class) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            throw $this->errorDecoder->decode($this->metadata->interface . '::' . $method, $request, $response);
        }

        if ($metadata->returnType === 'void') {
            return null;
        }

        if ($metadata->returnType === 'never') {
            throw new DecodingFailed(sprintf(
                '%s::%s() is declared never, but %s %s answered with status %d.',
                $this->metadata->interface,
                $method,
                $request->getMethod(),
                (string) $request->getUri(),
                $response->getStatusCode(),
            ));
        }

        if ($metadata->nullable && trim((string) $response->getBody()) === '') {
            return null;
        }

        return $this->decoder->decode($response, $metadata->returnType);
    }
}
