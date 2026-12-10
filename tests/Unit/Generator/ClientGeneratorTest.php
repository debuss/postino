<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Generator;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Codec\JsonBodyEncoder;
use Postino\Codec\JsonResponseDecoder;
use Postino\Generator\ClassNamer;
use Postino\Generator\ClientGenerator;
use Postino\Metadata\MetadataReader;
use Postino\Runtime\Invoker;
use Postino\Runtime\RequestBuilder;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\SignaturesClientInterface;
use Postino\Tests\Support\FakeHttpClient;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

#[CoversClass(ClientGenerator::class)]
final class ClientGeneratorTest extends TestCase
{
    private const NAMESPACE = 'Postino\Tests\Generated\ClientGeneratorTest';

    private static string $source;

    private static ClientGenerator $generator;

    public static function setUpBeforeClass(): void
    {
        self::$generator = new ClientGenerator(new ClassNamer(self::NAMESPACE));
        self::$source = self::$generator->generate(SignaturesClientInterface::class);
        eval(self::$source);
    }

    public function testClassNameComesFromTheNamer(): void
    {
        self::assertSame(
            self::NAMESPACE . '\Postino\Tests\Fixtures\SignaturesClient',
            self::$generator->className(SignaturesClientInterface::class),
        );
    }

    public function testSourceIsStrictAndHasNoOpeningTag(): void
    {
        self::assertStringStartsWith("declare(strict_types=1);\n\nnamespace " . self::NAMESPACE . '\Postino\Tests\Fixtures;', self::$source);
        self::assertStringNotContainsString('<?php', self::$source);
    }

    public function testMethodDocblocksAreNotCopied(): void
    {
        // A docblock of the interface may use names relative to its namespace.
        self::assertStringNotContainsString('@return list<string>', self::$source);
        self::assertStringNotContainsString('@param array<string, mixed>', self::$source);
        self::assertFalse((new ReflectionClass($this->generatedClass()))->getMethod('tags')->getDocComment());
    }

    public function testGeneratesAFinalClassImplementingTheInterface(): void
    {
        $class = new ReflectionClass($this->generatedClass());

        self::assertTrue($class->isFinal());
        self::assertTrue($class->implementsInterface(SignaturesClientInterface::class));

        $constructor = $class->getConstructor();
        self::assertNotNull($constructor);
        $type = $constructor->getParameters()[0]->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);
        self::assertSame(Invoker::class, $type->getName());
    }

    public function testCopiesSignatures(): void
    {
        $class = new ReflectionClass($this->generatedClass());

        $search = $class->getMethod('search');
        self::assertSame('?Postino\Tests\Fixtures\Dto\UserDto', (string) $search->getReturnType());
        $params = $search->getParameters();
        self::assertSame(['q', 'limit', 'sort', 'page'], array_map(static fn(ReflectionParameter $p): string => $p->getName(), $params));
        self::assertSame(30, $params[1]->getDefaultValue());
        self::assertSame(Sort::Created, $params[2]->getDefaultValue());
        self::assertSame('string|int|null', (string) $params[3]->getType());

        $tags = $class->getMethod('tags')->getParameters();
        self::assertTrue($tags[1]->isVariadic());

        $byRef = $class->getMethod('byRef')->getParameters();
        self::assertTrue($byRef[0]->isPassedByReference());

        self::assertSame('never', (string) $class->getMethod('never')->getReturnType());
        self::assertNull($class->getMethod('untyped')->getReturnType());
    }

    public function testStripsAttributes(): void
    {
        $class = new ReflectionClass($this->generatedClass());

        foreach ($class->getMethods() as $method) {
            self::assertSame([], $method->getAttributes(), $method->getName());
            foreach ($method->getParameters() as $parameter) {
                self::assertSame([], $parameter->getAttributes(), $method->getName() . '($' . $parameter->getName() . ')');
            }
        }
        self::assertStringNotContainsString('#[', self::$source);
    }

    public function testPassesArgumentsAsAnExplicitArray(): void
    {
        self::assertStringNotContainsString('func_get_args', self::$source);
        self::assertMatchesRegularExpression(
            '/return \$this->invoker->invoke\(\'search\', \[\$q, \$limit, \$sort, \$page\]\);/',
            self::$source,
        );
        self::assertMatchesRegularExpression('/return \$this->invoker->invoke\(\'tags\', \[\$id, \$tags\]\);/', self::$source);
    }

    public function testVoidAndNeverMethodsDoNotReturn(): void
    {
        self::assertMatchesRegularExpression('/function nothing\(\): void\s*\{\s*\$this->invoker->invoke\(\'nothing\', \[\]\);\s*\}/', self::$source);
        self::assertMatchesRegularExpression('/function never\(\): never\s*\{\s*\$this->invoker->invoke\(\'never\', \[\]\);\s*\}/', self::$source);
    }

    public function testOptionalParametersThatWereNotPassedAreForwarded(): void
    {
        $http = new FakeHttpClient();
        $http->queue(200, '');
        $psr17 = new Psr17Factory();
        $invoker = new Invoker(
            (new MetadataReader())->read(SignaturesClientInterface::class),
            'https://api.test',
            [],
            new RequestBuilder($psr17, $psr17, new JsonBodyEncoder()),
            $http,
            new JsonResponseDecoder(),
        );
        $class = $this->generatedClass();
        $client = new $class($invoker);
        self::assertInstanceOf(SignaturesClientInterface::class, $client);

        self::assertNull($client->search('php'));
        self::assertSame('https://api.test/search?q=php&limit=30&sort=created', (string) $http->lastRequest()->getUri());
    }

    /**
     * @return class-string
     */
    private function generatedClass(): string
    {
        $class = self::$generator->className(SignaturesClientInterface::class);
        if (!class_exists($class, false)) {
            self::fail(sprintf('%s is not loaded.', $class));
        }

        return $class;
    }
}
