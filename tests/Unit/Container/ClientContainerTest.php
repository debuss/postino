<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Container;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\ClientFactory;
use Postino\Container\ClientContainer;
use Postino\Exception\ClientCreationFailed;
use Postino\Exception\ClientNotFound;
use Postino\Exception\InvalidClientDefinition;
use Postino\Generator\ClassNamer;
use Postino\Generator\ClientGenerator;
use Postino\Tests\Fixtures\Configured\ConfiguredClientInterface;
use Postino\Tests\Fixtures\Configured\InvalidConfiguredClientInterface;
use Postino\Tests\Fixtures\Configured\ItemNotFound;
use Postino\Tests\Fixtures\Configured\NotFoundErrorDecoder;
use Postino\Tests\Fixtures\Configured\UnconfiguredClientInterface;
use Postino\Tests\Fixtures\NotAnInterface;
use Postino\Tests\Support\FakeHttpClient;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use stdClass;

#[CoversClass(ClientContainer::class)]
#[CoversClass(ClientNotFound::class)]
#[CoversClass(ClientCreationFailed::class)]
final class ClientContainerTest extends TestCase
{
    private FakeHttpClient $http;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    public function testHasTheAnnotatedInterfacesAndTheOnesWithABaseUrl(): void
    {
        $container = $this->container([UnconfiguredClientInterface::class => 'https://api.test']);

        self::assertTrue($container->has(ConfiguredClientInterface::class));
        self::assertTrue($container->has(UnconfiguredClientInterface::class));
        self::assertFalse($this->container()->has(UnconfiguredClientInterface::class));
        self::assertFalse($container->has(NotAnInterface::class));
        self::assertFalse($container->has('App\Missing'));
    }

    public function testCreatesEachClientOnce(): void
    {
        $container = $this->container();
        $client = $container->get(ConfiguredClientInterface::class);

        self::assertInstanceOf(ConfiguredClientInterface::class, $client);
        self::assertSame($client, $container->get(ConfiguredClientInterface::class));
    }

    public function testBaseUrlGivenToTheContainerWins(): void
    {
        $this->http->queueJson('item');

        $this->container([ConfiguredClientInterface::class => 'https://staging.test'])
            ->get(ConfiguredClientInterface::class)
            ->item(1);

        self::assertSame('https://staging.test/items/1', (string) $this->http->lastRequest()->getUri());
    }

    public function testErrorDecoderIsResolvedFromTheContainer(): void
    {
        $this->http->queue(404);
        $services = $this->services([NotFoundErrorDecoder::class => new NotFoundErrorDecoder('From the container')]);

        $this->expectException(ItemNotFound::class);
        $this->expectExceptionMessage('From the container: ');

        $this->container([], $services)->get(ConfiguredClientInterface::class)->item(1);
    }

    public function testErrorDecoderIsCreatedWhenTheContainerDoesNotHaveIt(): void
    {
        $this->http->queue(404);

        $this->expectException(ItemNotFound::class);
        $this->expectExceptionMessage('Not found: ');

        $this->container([], $this->services([]))->get(ConfiguredClientInterface::class)->item(1);
    }

    public function testThrowsANotFoundExceptionForAnUnknownClient(): void
    {
        $this->expectException(NotFoundExceptionInterface::class);
        $this->expectExceptionMessage(
            UnconfiguredClientInterface::class . ' is not a client interface: add #[HttpClient] to it, or give its base URL to the ClientContainer.',
        );

        $this->container()->get(UnconfiguredClientInterface::class);
    }

    public function testWrapsTheErrorsOfTheCreation(): void
    {
        try {
            $this->container()->get(InvalidConfiguredClientInterface::class);
            self::fail('No exception thrown.');
        } catch (ContainerExceptionInterface $e) {
            self::assertInstanceOf(ClientCreationFailed::class, $e);
            self::assertInstanceOf(InvalidClientDefinition::class, $e->getPrevious());
            self::assertStringStartsWith('Cannot create the client ' . InvalidConfiguredClientInterface::class . ': ', $e->getMessage());
        }
    }

    public function testRejectsAnErrorDecoderOfAnotherTypeFromTheContainer(): void
    {
        $this->expectException(ClientCreationFailed::class);
        $this->expectExceptionMessage('The container gives a stdClass for ' . NotFoundErrorDecoder::class . '.');

        $this->container([], $this->services([NotFoundErrorDecoder::class => new stdClass()]))->get(ConfiguredClientInterface::class);
    }

    /**
     * @param array<class-string, string> $baseUrls
     */
    private function container(array $baseUrls = [], ?ContainerInterface $services = null): ClientContainer
    {
        $psr17 = new Psr17Factory();
        $factory = new ClientFactory(
            $this->http,
            $psr17,
            $psr17,
            generator: new ClientGenerator(new ClassNamer('Postino\Tests\Generated\ClientContainerTest\\' . $this->name())),
        );

        return new ClientContainer($factory, $baseUrls, $services);
    }

    /**
     * @param array<string, object> $services
     */
    private function services(array $services): ContainerInterface
    {
        return new class ($services) implements ContainerInterface {
            /**
             * @param array<string, object> $services
             */
            public function __construct(private readonly array $services) {}

            public function get(string $id): object
            {
                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return isset($this->services[$id]);
            }
        };
    }
}
