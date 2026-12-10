<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Runtime;

use ArrayIterator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Codec\JsonBodyEncoder;
use Postino\Exception\InvalidArgument;
use Postino\Metadata\ClientMetadata;
use Postino\Metadata\MetadataReader;
use Postino\Runtime\RequestBuilder;
use Postino\Tests\Fixtures\Dto\Priority;
use Postino\Tests\Fixtures\Dto\Slug;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\FormsClientInterface;
use Postino\Tests\Support\TempDirectory;
use Psr\Http\Message\RequestInterface;
use SplFileInfo;

#[CoversClass(RequestBuilder::class)]
final class FormsAndMapsTest extends TestCase
{
    private static ClientMetadata $client;

    public static function setUpBeforeClass(): void
    {
        self::$client = (new MetadataReader())->read(FormsClientInterface::class);
    }

    public function testFormFieldsAreUrlEncoded(): void
    {
        $request = $this->build('login', ['jane doe', 'p&ss=é']);

        self::assertSame('POST', $request->getMethod());
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        self::assertSame('username=jane+doe&pass+word=p%26ss%3D%C3%A9', (string) $request->getBody());
    }

    public function testFormFieldsFollowTheQueryRules(): void
    {
        self::assertSame('username=full_name', (string) $this->build('login', [Sort::FullName, null])->getBody());
        self::assertSame('username=true&pass+word=9', (string) $this->build('login', [true, Priority::High])->getBody());
        self::assertSame('username%5B0%5D=a&username%5B1%5D=b', (string) $this->build('login', [['a', null, 'b']])->getBody());
    }

    public function testFormWithoutValuesSendsAnEmptyBody(): void
    {
        $request = $this->build('login', [null]);

        self::assertSame('', (string) $request->getBody());
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
    }

    public function testFormContentTypeCanBeOverridden(): void
    {
        $request = $this->build('loginWithContentType', ['jane', 'application/x-www-form-urlencoded; charset=utf-8']);

        self::assertSame('application/x-www-form-urlencoded; charset=utf-8', $request->getHeaderLine('Content-Type'));
    }

    public function testMultipartTextParts(): void
    {
        $request = $this->build('upload', ['content', new Slug('My "title"')]);
        $boundary = $this->boundary($request);

        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            "--$boundary\r\n"
            . "Content-Disposition: form-data; name=\"file\"\r\n\r\ncontent\r\n"
            . "--$boundary\r\n"
            . "Content-Disposition: form-data; name=\"title\"\r\n\r\nMy \"title\"\r\n"
            . "--$boundary--\r\n",
            (string) $request->getBody(),
        );
    }

    public function testEachRequestHasItsOwnBoundary(): void
    {
        self::assertNotSame(
            $this->boundary($this->build('upload', ['a'])),
            $this->boundary($this->build('upload', ['a'])),
        );
    }

    public function testMultipartContentTypeIsAlwaysSetForTheBoundary(): void
    {
        $request = $this->build('upload', ['a', null, 'text/plain']);

        self::assertStringStartsWith('multipart/form-data; boundary=postino-', $request->getHeaderLine('Content-Type'));
    }

    public function testMultipartStreamIsAFile(): void
    {
        $directory = TempDirectory::create('postino-multipart-');
        try {
            file_put_contents($directory . '/photo.png', 'PNG');
            $psr17 = new Psr17Factory();
            $fileStream = $psr17->createStreamFromFile($directory . '/photo.png');
            $fileStream->read(1);
            $memoryStream = $psr17->createStream('raw');

            $file = (string) $this->build('upload', [$fileStream])->getBody();
            $memory = (string) $this->build('upload', [$memoryStream])->getBody();
        } finally {
            TempDirectory::remove($directory);
        }

        self::assertStringContainsString(
            "Content-Disposition: form-data; name=\"file\"; filename=\"photo.png\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\nPNG\r\n",
            $file,
        );
        self::assertStringContainsString(
            "Content-Disposition: form-data; name=\"file\"; filename=\"file\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\nraw\r\n",
            $memory,
        );
    }

    public function testMultipartSplFileInfoIsAFile(): void
    {
        $directory = TempDirectory::create('postino-multipart-');
        try {
            file_put_contents($directory . '/data.json', '{"a":1}');
            $body = (string) $this->build('upload', [new SplFileInfo($directory . '/data.json')])->getBody();
        } finally {
            TempDirectory::remove($directory);
        }

        self::assertStringContainsString(
            "Content-Disposition: form-data; name=\"file\"; filename=\"data.json\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n{\"a\":1}\r\n",
            $body,
        );
    }

    public function testMultipartUnreadableFileIsRejected(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('upload(): #[Part] "file" cannot read the file "/nonexistent/postino.txt".');

        $this->build('upload', [new SplFileInfo('/nonexistent/postino.txt')]);
    }

    public function testMultipartPartAttributeGivesNameFilenameAndContentType(): void
    {
        $body = (string) $this->build('uploadNamed', ["a,b\n1,2", 'Hi'])->getBody();

        self::assertStringContainsString(
            "Content-Disposition: form-data; name=\"document\"; filename=\"report.csv\"\r\n"
            . "Content-Type: text/csv\r\n\r\na,b\n1,2\r\n",
            $body,
        );
        self::assertStringContainsString(
            "Content-Disposition: form-data; name=\"note\"\r\n"
            . "Content-Type: text/plain; charset=utf-8\r\n\r\nHi\r\n",
            $body,
        );
    }

    public function testMultipartListSendsOnePartPerItem(): void
    {
        $body = (string) $this->build('upload', [['one', null, 'two']])->getBody();

        self::assertSame(2, substr_count($body, 'name="file"'));
        self::assertStringContainsString("\r\n\r\none\r\n", $body);
        self::assertStringContainsString("\r\n\r\ntwo\r\n", $body);
    }

    public function testMultipartNamesAreEscaped(): void
    {
        $directory = TempDirectory::create('postino-multipart-');
        try {
            file_put_contents($directory . '/a"b.txt', 'x');
            $body = (string) $this->build('upload', [new SplFileInfo($directory . '/a"b.txt')])->getBody();
        } finally {
            TempDirectory::remove($directory);
        }

        self::assertStringContainsString('filename="a%22b.txt"', $body);
    }

    public function testMultipartRejectsValuesThatAreNotScalars(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('upload(): #[Part] "file" expects a scalar, a Stringable or a backed enum, stdClass given.');

        $this->build('upload', [new \stdClass()]);
    }

    public function testQueryMapAddsItsEntries(): void
    {
        self::assertSame(
            'https://api.test/search?q=php&state=open&labels%5B0%5D=bug&priority=9&draft=false',
            $this->uri('search', ['php', ['state' => 'open', 'labels' => ['bug'], 'priority' => Priority::High, 'draft' => false, 'skip' => null]]),
        );
    }

    public function testQueryMapAndQueryParametersAreAppliedInOrder(): void
    {
        self::assertSame(
            'https://api.test/search?q=map&sort=param',
            $this->uri('search', ['param', ['q' => 'map', 'sort' => 'map'], 'param']),
        );
    }

    public function testNullQueryMapIsOmitted(): void
    {
        self::assertSame('https://api.test/search', $this->uri('search', [null, null]));
    }

    public function testQueryMapAcceptsATraversable(): void
    {
        self::assertSame('https://api.test/search?a=1', $this->uri('search', [null, new ArrayIterator(['a' => 1])]));
    }

    public function testQueryMapRejectsAValueThatIsNotAnArray(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('search(): #[QueryMap] "filters" expects an array, string given.');

        $this->build('search', [null, 'state=open']);
    }

    public function testQueryMapRejectsIntegerKeys(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('search(): #[QueryMap] "filters" expects non-empty string keys, 0 given.');

        $this->build('search', [null, ['open']]);
    }

    public function testHeaderMapSendsItsEntries(): void
    {
        $request = $this->build('headers', [['X-One' => '1', 'X-Many' => ['a', 'b'], 'X-Null' => null, 'X-Last' => 'map'], 'param'], ['X-One' => 'factory']);

        self::assertSame('1', $request->getHeaderLine('X-One'));
        self::assertSame(['a', 'b'], $request->getHeader('X-Many'));
        self::assertFalse($request->hasHeader('X-Null'));
        self::assertSame('param', $request->getHeaderLine('X-Last'));
    }

    public function testHeaderMapRejectsAValueThatIsNotAnArray(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('untypedHeaders(): #[HeaderMap] "headers" expects an array, int given.');

        $this->build('untypedHeaders', [42]);
    }

    private function boundary(RequestInterface $request): string
    {
        self::assertSame(1, preg_match('/^multipart\/form-data; boundary=(postino-[0-9a-f]{32})$/', $request->getHeaderLine('Content-Type'), $matches));

        return $matches[1];
    }

    /**
     * @param array<int, mixed>     $args
     * @param array<string, string> $headers
     */
    private function build(string $method, array $args, array $headers = []): RequestInterface
    {
        $psr17 = new Psr17Factory();

        return (new RequestBuilder($psr17, $psr17, new JsonBodyEncoder()))
            ->build(self::$client->method($method), $args, 'https://api.test', $headers);
    }

    /**
     * @param array<int, mixed> $args
     */
    private function uri(string $method, array $args): string
    {
        return (string) $this->build($method, $args)->getUri();
    }
}
