<?php

declare(strict_types=1);

namespace Postino\Container;

use Postino\Attribute\HttpClient;
use Postino\ClientFactory;
use Postino\Codec\ErrorDecoder;
use Postino\Exception\ClientCreationFailed;
use Postino\Exception\ClientNotFound;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use Throwable;

/**
 * A PSR-11 container of the client interfaces: it creates, once, any interface annotated with
 * #[HttpClient] or given a base URL. Use it as a delegate of your container, or call it from
 * your factories.
 *
 *     $clients = new ClientContainer($factory, baseUrls: [GithubClientInterface::class => $url]);
 *     $github = $clients->get(GithubClientInterface::class);
 */
final class ClientContainer implements ContainerInterface
{
    /** @var array<string, object> */
    private array $clients = [];

    /**
     * @param array<class-string, string> $baseUrls  base URLs by interface, over the one of #[HttpClient]
     *                                               (e.g. from the configuration of each environment)
     * @param ContainerInterface|null     $container resolves the error decoders of #[HttpClient], which
     *                                               are otherwise created without arguments
     */
    public function __construct(
        private readonly ClientFactory $factory,
        private readonly array $baseUrls = [],
        private readonly ?ContainerInterface $container = null,
    ) {}

    public function has(string $id): bool
    {
        return isset($this->clients[$id])
            || (interface_exists($id) && (isset($this->baseUrls[$id]) || self::httpClient($id) !== null));
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : object)
     *
     * @throws ClientNotFound       when $id is not a client interface of this container
     * @throws ClientCreationFailed when the client cannot be created
     */
    public function get(string $id): object
    {
        if (isset($this->clients[$id])) {
            return $this->clients[$id];
        }

        if (!$this->has($id)) {
            throw new ClientNotFound(sprintf(
                '%s is not a client interface: add #[HttpClient] to it, or give its base URL to the ClientContainer.',
                $id,
            ));
        }

        /** @var class-string $id */
        try {
            return $this->clients[$id] = $this->factory->create(
                $id,
                $this->baseUrls[$id] ?? null,
                errorDecoder: $this->errorDecoder(self::httpClient($id)?->errorDecoder),
            );
        } catch (Throwable $e) {
            throw new ClientCreationFailed(sprintf('Cannot create the client %s: %s', $id, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @param string|null $class the error decoder of #[HttpClient], validated by the factory
     */
    private function errorDecoder(?string $class): ?ErrorDecoder
    {
        if ($class === null || $this->container === null || !$this->container->has($class)) {
            return null;
        }

        $decoder = $this->container->get($class);
        if (!$decoder instanceof ErrorDecoder) {
            throw new ClientCreationFailed(sprintf('The container gives a %s for %s.', get_debug_type($decoder), $class));
        }

        return $decoder;
    }

    /**
     * @param class-string $interface
     */
    private static function httpClient(string $interface): ?HttpClient
    {
        $attributes = (new ReflectionClass($interface))->getAttributes(HttpClient::class);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }
}
