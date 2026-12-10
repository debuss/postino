<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Loader;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Exception\LoadingFailed;
use Postino\Loader\FileCacheLoader;
use Postino\Tests\Fixtures\PingClientInterface;
use Postino\Tests\Support\TempDirectory;
use ReflectionClass;

#[CoversClass(FileCacheLoader::class)]
final class FileCacheLoaderTest extends TestCase
{
    private const NAMESPACE = 'Postino\Tests\Generated\FileCacheLoaderTest';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create('postino-loader-');
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testWritesOneFilePerClassAndIncludesIt(): void
    {
        $loader = new FileCacheLoader($this->directory . '/nested/cache/');
        $class = $this->uniqueClass();

        $loader->load($class, PingClientInterface::class, fn(): string => $this->source($class));

        self::assertTrue(class_exists($class, false));
        $file = $loader->fileFor($class);
        self::assertSame($this->directory . '/nested/cache/' . str_replace('\\', '_', $class) . '.php', $file);
        self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);", (string) file_get_contents($file));
        self::assertSame([basename($file)], array_values(array_diff((array) scandir(dirname($file)), ['.', '..'])), 'no temporary file left behind');
    }

    public function testReusesAFreshCacheFileWithoutGenerating(): void
    {
        $loader = new FileCacheLoader($this->directory);
        $class = $this->uniqueClass();
        file_put_contents($loader->fileFor($class), "<?php\n\n" . $this->source($class));
        touch($loader->fileFor($class), $this->interfaceTime() + 10);

        $loader->load($class, PingClientInterface::class, static fn(): string => self::fail('The source must not be generated.'));

        self::assertTrue(class_exists($class, false));
    }

    public function testRegeneratesWhenTheInterfaceIsNewerThanTheCache(): void
    {
        $loader = new FileCacheLoader($this->directory);
        $class = $this->uniqueClass();
        file_put_contents($loader->fileFor($class), "<?php\n\nthrow new \\LogicException('stale cache included');\n");
        touch($loader->fileFor($class), $this->interfaceTime() - 10);

        $loader->load($class, PingClientInterface::class, fn(): string => $this->source($class));

        self::assertTrue(class_exists($class, false));
        self::assertStringContainsString('final class', (string) file_get_contents($loader->fileFor($class)));
    }

    public function testFailsWhenTheDirectoryCannotBeCreated(): void
    {
        $blocker = $this->directory . '/not-a-directory';
        file_put_contents($blocker, '');
        $loader = new FileCacheLoader($blocker . '/cache');

        $this->expectException(LoadingFailed::class);
        $this->expectExceptionMessage('Cannot create the cache directory');

        $loader->load($this->uniqueClass(), PingClientInterface::class, fn(): string => 'unused');
    }

    private function uniqueClass(): string
    {
        return self::NAMESPACE . '\C' . bin2hex(random_bytes(6));
    }

    private function source(string $class): string
    {
        $separator = (int) strrpos($class, '\\');

        return sprintf(
            "declare(strict_types=1);\n\nnamespace %s;\n\nfinal class %s {}\n",
            substr($class, 0, $separator),
            substr($class, $separator + 1),
        );
    }

    private function interfaceTime(): int
    {
        return (int) filemtime((string) (new ReflectionClass(PingClientInterface::class))->getFileName());
    }
}
