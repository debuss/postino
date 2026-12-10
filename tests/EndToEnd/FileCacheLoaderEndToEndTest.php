<?php

declare(strict_types=1);

namespace Postino\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\CoversNothing;
use Postino\Generator\ClassNamer;
use Postino\Loader\ClassLoader;
use Postino\Loader\FileCacheLoader;
use Postino\Tests\Fixtures\GithubClientInterface;
use Postino\Tests\Support\TempDirectory;
use ReflectionClass;

#[CoversNothing]
final class FileCacheLoaderEndToEndTest extends EndToEndTestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = TempDirectory::create('postino-e2e-');
    }

    public static function tearDownAfterClass(): void
    {
        TempDirectory::remove(self::$directory);
    }

    public function testTheGeneratedClassIsCachedAsAPhpFile(): void
    {
        $class = (new ClassNamer($this->generatedNamespace()))->generatedName(GithubClientInterface::class);
        $file = (new FileCacheLoader(self::$directory))->fileFor($class);

        self::assertFileExists($file);
        self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace Postino\\Tests\\Generated\\FileCache\\", (string) file_get_contents($file));
        if (!class_exists($class, false)) {
            self::fail(sprintf('%s is not loaded.', $class));
        }
        self::assertSame($file, (new ReflectionClass($class))->getFileName());
    }

    protected function loader(): ClassLoader
    {
        return new FileCacheLoader(self::$directory);
    }

    protected function generatedNamespace(): string
    {
        return 'Postino\Tests\Generated\FileCache';
    }
}
