<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Runtime;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Codec\JsonBodyEncoder;
use Postino\Exception\InvalidArgument;
use Postino\Metadata\ClientMetadata;
use Postino\Metadata\MetadataReader;
use Postino\Runtime\RequestBuilder;
use Postino\Tests\Fixtures\Dto\Color;
use Postino\Tests\Fixtures\Dto\NewIssue;
use Postino\Tests\Fixtures\Dto\Priority;
use Postino\Tests\Fixtures\Dto\Slug;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\RequestRulesClientInterface;
use Psr\Http\Message\RequestInterface;
use stdClass;

#[CoversClass(RequestBuilder::class)]
final class RequestBuilderTest extends TestCase
{
    private static ClientMetadata $client;

    public static function setUpBeforeClass(): void
    {
        self::$client = (new MetadataReader())->read(RequestRulesClientInterface::class);
    }

    public function testJoinsBaseUrlAndPathWithASingleSlash(): void
    {
        self::assertSame('https://api.test/v1/items/42', $this->uri('path', [42], 'https://api.test/v1/'));
        self::assertSame('https://api.test/v1/items/42', $this->uri('path', [42], 'https://api.test/v1'));
        self::assertSame('GET', $this->build('path', [42])->getMethod());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function pathValues(): iterable
    {
        yield 'string is raw-url-encoded' => ['a b/c?d', 'a%20b%2Fc%3Fd'];
        yield 'int' => [42, '42'];
        yield 'float' => [1.5, '1.5'];
        yield 'bool' => [true, 'true'];
        yield 'Stringable' => [new Slug('hello world'), 'hello%20world'];
        yield 'string-backed enum' => [Sort::FullName, 'full_name'];
        yield 'int-backed enum' => [Priority::High, '9'];
        yield 'braces are encoded' => ['{id}', '%7Bid%7D'];
    }

    #[DataProvider('pathValues')]
    public function testReplacesPathPlaceholders(mixed $value, string $encoded): void
    {
        self::assertSame('https://api.test/items/' . $encoded, $this->uri('path', [$value]));
    }

    public function testPathNameCanBeOverridden(): void
    {
        self::assertSame('https://api.test/items/a/b', $this->uri('renamedPath', ['a', 'b']));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidScalars(): iterable
    {
        yield 'array' => [['a']];
        yield 'object' => [new stdClass()];
        yield 'pure enum' => [Color::Red];
        yield 'null' => [null];
    }

    #[DataProvider('invalidScalars')]
    public function testRejectsPathValuesThatAreNotScalar(mixed $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf(
            'path(): #[Path] "id" expects a scalar, a Stringable or a backed enum, %s given.',
            get_debug_type($value),
        ));

        $this->build('path', [$value]);
    }

    public function testOmitsNullQueryValues(): void
    {
        self::assertSame('https://api.test/search', $this->uri('query', [null, null]));
        self::assertSame('https://api.test/search', $this->uri('query', []));
        self::assertSame('https://api.test/search?per-page=10', $this->uri('query', [null, 10]));
        self::assertSame('https://api.test/search?q%5B0%5D=a&q%5B1%5D=b', $this->uri('query', [['a', null, 'b']]));
        self::assertSame('https://api.test/search?q%5Bx%5D=a&q%5Bz%5D=b', $this->uri('query', [['x' => 'a', 'y' => null, 'z' => 'b']]));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function queryValues(): iterable
    {
        yield 'string (RFC 3986)' => ['a b&c', 'q=a%20b%26c'];
        yield 'int' => [3, 'q=3'];
        yield 'float' => [0.5, 'q=0.5'];
        yield 'true' => [true, 'q=true'];
        yield 'false' => [false, 'q=false'];
        yield 'backed enum' => [Sort::Created, 'q=created'];
        yield 'Stringable' => [new Slug('x y'), 'q=x%20y'];
        yield 'list' => [['a', 'b'], 'q%5B0%5D=a&q%5B1%5D=b'];
        yield 'map with nested values' => [
            ['sort' => Sort::FullName, 'draft' => false, 'skip' => null, 'ids' => [1, 2]],
            'q%5Bsort%5D=full_name&q%5Bdraft%5D=false&q%5Bids%5D%5B0%5D=1&q%5Bids%5D%5B1%5D=2',
        ];
    }

    #[DataProvider('queryValues')]
    public function testBuildsTheQueryString(mixed $value, string $query): void
    {
        self::assertSame('https://api.test/search?' . $query, $this->uri('query', [$value]));
    }

    public function testRejectsQueryValuesThatAreNotScalar(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('query(): #[Query] "q" expects a scalar, a Stringable or a backed enum, stdClass given.');

        $this->build('query', [['nested' => new stdClass()]]);
    }

    public function testAppendsToAQueryStringAlreadyInThePath(): void
    {
        self::assertSame('https://api.test/search?type=repo&q=postino', $this->uri('queryOnTopOfPathQuery', ['postino']));
    }

    public function testVariadicQueryIsSentAsAnArray(): void
    {
        self::assertSame('https://api.test/tags?tags%5B0%5D=a&tags%5B1%5D=b', $this->uri('variadicQuery', [['a', 'b']]));
    }

    public function testOmitsNullHeaders(): void
    {
        $request = $this->build('headers', [null, null]);

        self::assertFalse($request->hasHeader('X-Trace'));
        self::assertSame('method', $request->getHeaderLine('X-Layer'));
    }

    public function testHeaderPrecedenceIsBaseThenMethodThenParameters(): void
    {
        $base = ['X-Layer' => 'base', 'X-Base' => 'yes', 'X-Method' => 'base'];

        $request = $this->build('headers', [null, null], $base);
        self::assertSame('method', $request->getHeaderLine('X-Layer'));
        self::assertSame('yes', $request->getHeaderLine('X-Base'));
        self::assertSame('yes', $request->getHeaderLine('X-Method'));

        $request = $this->build('headers', ['param', null], $base);
        self::assertSame('param', $request->getHeaderLine('X-Layer'));
        self::assertSame(['param'], $request->getHeader('x-layer'), 'header names are case-insensitive');
    }

    public function testBaseHeadersAreOverriddenCaseInsensitively(): void
    {
        $request = $this->build('path', [1], ['accept' => 'text/plain', 'Accept' => 'application/json']);

        self::assertSame(['application/json'], $request->getHeader('Accept'));
    }

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function headerValues(): iterable
    {
        yield 'string' => ['abc', ['abc']];
        yield 'int' => [12, ['12']];
        yield 'bool' => [false, ['false']];
        yield 'backed enum' => [Priority::Low, ['1']];
        yield 'Stringable' => [new Slug('s'), ['s']];
        yield 'list' => [['a', null, Sort::Created], ['a', 'created']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('headerValues')]
    public function testNormalizesHeaderValues(mixed $value, array $expected): void
    {
        self::assertSame($expected, $this->build('headers', [null, $value])->getHeader('X-Trace'));
    }

    public function testEmptyHeaderListIsOmitted(): void
    {
        self::assertFalse($this->build('headers', [null, []])->hasHeader('X-Trace'));
    }

    public function testEncodesTheBodyAndSetsItsContentType(): void
    {
        $request = $this->build('body', [new NewIssue('Bug')]);

        self::assertSame('POST', $request->getMethod());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"title":"Bug","body":"","labels":[]}', (string) $request->getBody());
    }

    public function testKeepsAContentTypeSetByMethodHeaders(): void
    {
        $request = $this->build('bodyWithContentType', [['a' => 1]]);

        self::assertSame(['application/merge-patch+json'], $request->getHeader('Content-Type'));
        self::assertSame('{"a":1}', (string) $request->getBody());
    }

    public function testKeepsAContentTypeSetByAHeaderParameter(): void
    {
        $request = $this->build('bodyWithHeaderParam', [['a' => 1], 'application/vnd.api+json']);

        self::assertSame(['application/vnd.api+json'], $request->getHeader('Content-Type'));
    }

    public function testKeepsAContentTypeSetByBaseHeaders(): void
    {
        $request = $this->build('body', [[1]], ['content-type' => 'application/x-ndjson']);

        self::assertSame(['application/x-ndjson'], $request->getHeader('Content-Type'));
    }

    public function testNullBodyIsNotSent(): void
    {
        $request = $this->build('optionalBody', [null]);

        self::assertSame('DELETE', $request->getMethod());
        self::assertFalse($request->hasHeader('Content-Type'));
        self::assertSame('', (string) $request->getBody());
    }

    /**
     * @param array<int, mixed>     $args
     * @param array<string, string> $headers
     */
    private function build(string $method, array $args, array $headers = [], string $baseUrl = 'https://api.test'): RequestInterface
    {
        $psr17 = new Psr17Factory();

        return (new RequestBuilder($psr17, $psr17, new JsonBodyEncoder()))
            ->build(self::$client->method($method), $args, $baseUrl, $headers);
    }

    /**
     * @param array<int, mixed> $args
     */
    private function uri(string $method, array $args, string $baseUrl = 'https://api.test'): string
    {
        return (string) $this->build($method, $args, [], $baseUrl)->getUri();
    }
}
