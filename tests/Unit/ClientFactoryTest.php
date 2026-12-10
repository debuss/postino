<?php

declare(strict_types=1);

namespace Postino\Tests\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\ClientFactory;
use Postino\Exception\InvalidClientDefinition;
use Postino\Exception\LoadingFailed;
use Postino\Generator\ClassNamer;
use Postino\Generator\ClientGenerator;
use Postino\Loader\ClassLoader;
use Postino\Tests\Fixtures\Collision\Pinger;
use Postino\Tests\Fixtures\Collision\PingerInterface;
use Postino\Tests\Fixtures\InheritingClientInterface;
use Postino\Tests\Fixtures\Invalid\BodyOnGetInterface;
use Postino\Tests\Fixtures\NotAnInterface;
use Postino\Tests\Fixtures\PingClientInterface;
use Postino\Tests\Support\FakeHttpClient;
use Postino\Tests\Support\SpyLoader;

#[CoversClass(ClientFactory::class)]
final class ClientFactoryTest extends TestCase
{
    private FakeHttpClient $http;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    public function testCreatesAWorkingClient(): void
    {
        $client = $this->factory($this->namespace())->create(InheritingClientInterface::class, 'https://api.test/', ['X-Token' => 't']);
        $this->http->queueJson('pong')->queueJson('ping');

        self::assertSame('pong', $client->pong());
        self::assertSame('ping', $client->ping());
        self::assertSame('https://api.test/pong', (string) $this->http->requests()[0]->getUri());
        self::assertSame('t', $this->http->requests()[1]->getHeaderLine('X-Token'));
    }

    public function testGeneratesAndLoadsOncePerInterface(): void
    {
        $loader = new SpyLoader();
        $factory = $this->factory($this->namespace(), $loader);

        $first = $factory->create(PingClientInterface::class, 'https://one.test');
        $second = $factory->create(PingClientInterface::class, 'https://two.test');
        $third = $this->factory($this->namespace(), $loader)->create(PingClientInterface::class, 'https://three.test');

        self::assertCount(1, $loader->loaded);
        self::assertNotSame($first, $second);
        self::assertSame($first::class, $third::class);

        $this->http->queueJson('a')->queueJson('b');
        $first->ping();
        $second->ping();
        self::assertSame('one.test', $this->http->requests()[0]->getUri()->getHost());
        self::assertSame('two.test', $this->http->requests()[1]->getUri()->getHost());
    }

    public function testRejectsAClass(): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage(NotAnInterface::class . ' is not an interface.');

        $this->factory($this->namespace())->create(NotAnInterface::class, 'https://api.test');
    }

    public function testRejectsAnUnknownName(): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage('App\Missing is not an interface.');

        // @phpstan-ignore argument.type (deliberately wrong input)
        $this->factory($this->namespace())->create('App\Missing', 'https://api.test');
    }

    public function testValidatesTheInterfaceBeforeGenerating(): void
    {
        $loader = new SpyLoader();

        try {
            $this->factory($this->namespace(), $loader)->create(BodyOnGetInterface::class, 'https://api.test');
            self::fail('An InvalidClientDefinition was expected.');
        } catch (InvalidClientDefinition $e) {
            self::assertStringContainsString(BodyOnGetInterface::class . '::search()', $e->getMessage());
        }

        self::assertSame([], $loader->loaded);
    }

    public function testFailsWhenTheLoaderDoesNotDefineTheClass(): void
    {
        $this->expectException(LoadingFailed::class);
        $this->expectExceptionMessage('The loader did not define the class');

        $this->factory($this->namespace(), new SpyLoader(null))->create(PingClientInterface::class, 'https://api.test');
    }

    public function testDetectsGeneratedNameCollisions(): void
    {
        $factory = $this->factory($this->namespace());
        $factory->create(Pinger::class, 'https://api.test');

        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage('does not implement ' . PingerInterface::class);

        $factory->create(PingerInterface::class, 'https://api.test');
    }

    private function factory(string $namespace, ?ClassLoader $loader = null): ClientFactory
    {
        $psr17 = new Psr17Factory();

        return new ClientFactory(
            $this->http,
            $psr17,
            $psr17,
            loader: $loader,
            generator: new ClientGenerator(new ClassNamer($namespace)),
        );
    }

    /**
     * A namespace per test, so that every test really generates its classes.
     */
    private function namespace(): string
    {
        return 'Postino\Tests\Generated\ClientFactoryTest\\' . $this->name();
    }
}
