<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Console\Application;
use Postino\Tests\Fixtures\Compile\Nested\GammaClientInterface;
use Postino\Tests\Support\TempDirectory;

#[CoversClass(Application::class)]
final class ApplicationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create('postino-cli-');
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testGeneratesTheClients(): void
    {
        [$code, $stdout, $stderr] = $this->runCli('generate', '--namespace=Postino\Tests\Generated\ApplicationTest', self::fixtures() . '/Nested', $this->directory);

        self::assertSame(0, $code, $stderr);
        $file = $this->directory . '/Postino_Tests_Generated_ApplicationTest_Postino_Tests_Fixtures_Compile_Nested_GammaClient.php';
        self::assertSame(GammaClientInterface::class . ' => ' . $file . "\n1 client(s) generated in " . $this->directory . ".\n", $stdout);
        self::assertFileExists($file);
    }

    public function testFailsOnAnInvalidClient(): void
    {
        [$code, $stdout, $stderr] = $this->runCli('generate', dirname(self::fixtures()) . '/Invalid', $this->directory);

        self::assertSame(1, $code);
        self::assertSame('', $stdout);
        self::assertStringContainsString('BadErrorDecoderInterface: the error decoder stdClass of #[HttpClient] is not a class implementing', $stderr);
    }

    public function testShowsTheHelp(): void
    {
        [$code, $stdout] = $this->runCli('--help');

        self::assertSame(0, $code);
        self::assertSame(Application::USAGE, $stdout);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function usageErrors(): iterable
    {
        yield 'no arguments' => [[], 'Usage:'];
        yield 'unknown command' => [['build'], 'Unknown command "build".'];
        yield 'unknown option' => [['generate', '--force', 'src', 'out'], 'Unknown option "--force".'];
        yield 'no output' => [['generate', 'src'], 'The directories of the interfaces and the output directory are needed.'];
    }

    /**
     * @param list<string> $arguments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('usageErrors')]
    public function testUsageErrors(array $arguments, string $message): void
    {
        [$code, $stdout, $stderr] = $this->runCli(...$arguments);

        self::assertSame(2, $code);
        self::assertSame('', $stdout);
        self::assertStringStartsWith($message, $stderr);
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(string ...$arguments): array
    {
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');
        self::assertNotFalse($stdout);
        self::assertNotFalse($stderr);

        $code = (new Application())->run(['postino', ...array_values($arguments)], $stdout, $stderr);
        rewind($stdout);
        rewind($stderr);

        return [$code, (string) stream_get_contents($stdout), (string) stream_get_contents($stderr)];
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/Compile';
    }
}
