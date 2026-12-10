<?php

declare(strict_types=1);

namespace Postino;

use Postino\Codec\BodyEncoder;
use Postino\Codec\DefaultErrorDecoder;
use Postino\Codec\ErrorDecoder;
use Postino\Codec\JsonBodyEncoder;
use Postino\Codec\JsonResponseDecoder;
use Postino\Codec\ResponseDecoder;
use Postino\Exception\InvalidClientDefinition;
use Postino\Exception\LoadingFailed;
use Postino\Generator\ClientGenerator;
use Postino\Loader\ClassLoader;
use Postino\Loader\EvalLoader;
use Postino\Metadata\ClientMetadata;
use Postino\Metadata\MetadataReader;
use Postino\Runtime\Invoker;
use Postino\Runtime\RequestBuilder;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Entry point: turns an attribute-annotated interface into a working HTTP client.
 *
 * Reflection and code generation happen at most once per interface per process.
 */
final class ClientFactory
{
    private readonly ResponseDecoder $decoder;
    private readonly ErrorDecoder $errorDecoder;
    private readonly ClassLoader $loader;
    private readonly MetadataReader $reader;
    private readonly ClientGenerator $generator;
    private readonly RequestBuilder $requestBuilder;

    /** @var array<string, ClientMetadata> */
    private array $metadata = [];

    public function __construct(
        private readonly ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?ResponseDecoder $decoder = null,
        ?BodyEncoder $encoder = null,
        ?ClassLoader $loader = null,
        ?MetadataReader $reader = null,
        ?ClientGenerator $generator = null,
        ?ErrorDecoder $errorDecoder = null,
    ) {
        $this->decoder = $decoder ?? new JsonResponseDecoder();
        $this->errorDecoder = $errorDecoder ?? new DefaultErrorDecoder();
        $this->loader = $loader ?? new EvalLoader();
        $this->reader = $reader ?? new MetadataReader();
        $this->generator = $generator ?? new ClientGenerator();
        $this->requestBuilder = new RequestBuilder($requestFactory, $streamFactory, $encoder ?? new JsonBodyEncoder());
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $interface    the client interface
     * @param string|null           $baseUrl      e.g. "https://api.github.com"; method paths are appended to it.
     *                                            Defaults to the base URL of #[HttpClient]
     * @param array<string, string> $headers      sent with every request (lowest precedence)
     * @param ErrorDecoder|null     $errorDecoder the error decoder of this client. Defaults to the one of
     *                                            #[HttpClient] (created without arguments), then of the factory
     *
     * @return T
     *
     * @throws InvalidClientDefinition when $interface is not a valid client interface, or has no base URL
     * @throws LoadingFailed           when the generated class cannot be loaded
     */
    public function create(
        string $interface,
        ?string $baseUrl = null,
        array $headers = [],
        ?ErrorDecoder $errorDecoder = null,
    ): object {
        $metadata = $this->metadata[$interface] ??= $this->reader->read($interface);
        $class = $this->generator->className($interface);

        // With autoloading: the classes generated at build time (vendor/bin/postino generate) are in the classmap.
        if (!class_exists($class)) {
            $this->load($class, $interface);
        }

        $client = new $class(new Invoker(
            $metadata,
            $baseUrl ?? $metadata->baseUrl ?? throw new InvalidClientDefinition(sprintf(
                '%s has no base URL: give one to create(), or add #[HttpClient(baseUrl: ...)] to the interface.',
                $interface,
            )),
            $headers,
            $this->requestBuilder,
            $this->httpClient,
            $this->decoder,
            $errorDecoder ?? ($metadata->errorDecoder === null ? $this->errorDecoder : new ($metadata->errorDecoder)()),
        ));

        if (!$client instanceof $interface) {
            throw new InvalidClientDefinition(sprintf(
                'The class %s does not implement %s: another interface maps to the same generated name.',
                $class,
                $interface,
            ));
        }

        return $client;
    }

    /**
     * @param class-string $interface
     *
     * @throws LoadingFailed when the loader did not define $class
     */
    private function load(string $class, string $interface): void
    {
        $this->loader->load($class, $interface, fn(): string => $this->generator->generate($interface));

        if (!class_exists($class, false)) {
            throw new LoadingFailed(sprintf('The loader did not define the class %s.', $class));
        }
    }
}
