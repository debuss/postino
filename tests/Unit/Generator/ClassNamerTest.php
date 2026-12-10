<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Generator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Generator\ClassNamer;

#[CoversClass(ClassNamer::class)]
final class ClassNamerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'Interface suffix stripped' => ['App\Clients\GithubClientInterface', 'Postino\Generated\App\Clients\GithubClient'];
        yield 'no suffix' => ['App\Clients\GithubClient', 'Postino\Generated\App\Clients\GithubClient'];
        yield 'leading backslash' => ['\App\Clients\GithubClientInterface', 'Postino\Generated\App\Clients\GithubClient'];
        yield 'global namespace' => ['GithubInterface', 'Postino\Generated\Github'];
        yield 'suffix only stripped at the end' => ['App\InterfaceClient', 'Postino\Generated\App\InterfaceClient'];
        yield 'namespace segment untouched' => ['App\Interface\Client', 'Postino\Generated\App\Interface\Client'];
        yield 'only the suffix' => ['App\Interface', 'Postino\Generated\App\Interface'];
        yield 'keyword kept with its suffix' => ['App\EchoInterface', 'Postino\Generated\App\EchoInterface'];
        yield 'keyword in another case' => ['App\ListInterface', 'Postino\Generated\App\ListInterface'];
        yield 'reserved type name kept with its suffix' => ['App\StringInterface', 'Postino\Generated\App\StringInterface'];
        yield 'soft reserved name kept with its suffix' => ['App\MixedInterface', 'Postino\Generated\App\MixedInterface'];
        yield 'name starting with a keyword' => ['App\EchoServerInterface', 'Postino\Generated\App\EchoServer'];
    }

    #[DataProvider('names')]
    public function testMapsInterfaceToGeneratedName(string $interface, string $expected): void
    {
        self::assertSame($expected, (new ClassNamer())->generatedName($interface));
    }

    public function testNamespaceIsConfigurable(): void
    {
        $namer = new ClassNamer('\My\Clients\\');

        self::assertSame('My\Clients\App\Github', $namer->generatedName('App\GithubInterface'));
    }
}
