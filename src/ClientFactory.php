<?php

declare(strict_types=1);

namespace Postino;

use Postino\Codec\BodyEncoder;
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
    ) {
        $this->decoder = $decoder ?? new JsonResponseDecoder();
        $this->loader = $loader ?? new EvalLoader();
        $this->reader = $reader ?? new MetadataReader();
        $this->generator = $generator ?? new ClientGenerator();
        $this->requestBuilder = new RequestBuilder($requestFactory, $streamFactory, $encoder ?? new JsonBodyEncoder());
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $interface the client interface
     * @param string                $baseUrl   e.g. "https://api.github.com"; method paths are appended to it
     * @param array<string, string> $headers   sent with every request (lowest precedence)
     *
     * @return T
     *
     * @throws InvalidClientDefinition when $interface is not a valid client interface
     * @throws LoadingFailed           when the generated class cannot be loaded
     */
    public function create(string $interface, string $baseUrl, array $headers = []): object
    {
        $metadata = $this->metadata[$interface] ??= $this->reader->read($interface);
        $class = $this->generator->className($interface);

        if (!class_exists($class, false)) {
            $this->load($class, $interface);
        }

        $client = new $class(new Invoker(
            $metadata,
            $baseUrl,
            $headers,
            $this->requestBuilder,
            $this->httpClient,
            $this->decoder,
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
