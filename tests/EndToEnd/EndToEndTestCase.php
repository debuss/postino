<?php

declare(strict_types=1);

namespace Postino\Tests\EndToEnd;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Postino\ClientFactory;
use Postino\Codec\ResponseDecoder;
use Postino\Codec\ValinorResponseDecoder;
use Postino\Exception\ClientException;
use Postino\Exception\DecodingFailed;
use Postino\Exception\PostinoException;
use Postino\Exception\ServerException;
use Postino\Generator\ClassNamer;
use Postino\Generator\ClientGenerator;
use Postino\Loader\ClassLoader;
use Postino\Tests\Fixtures\Dto\IssueDto;
use Postino\Tests\Fixtures\Dto\NewIssue;
use Postino\Tests\Fixtures\Dto\RepoDto;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\Dto\UserDto;
use Postino\Tests\Fixtures\GithubClientInterface;
use Postino\Tests\Support\FakeHttpClient;
use Psr\Http\Message\RequestInterface;

/**
 * The same end-to-end suite runs once per loader (see the subclasses).
 */
abstract class EndToEndTestCase extends TestCase
{
    protected FakeHttpClient $http;

    protected GithubClientInterface $github;

    abstract protected function loader(): ClassLoader;

    /**
     * Each loader generates into its own namespace, so that both really generate code.
     */
    abstract protected function generatedNamespace(): string;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->github = $this->client(new ValinorResponseDecoder());
    }

    public function testHydratesTheDeclaredReturnType(): void
    {
        $this->http->queueJson(['login' => 'debuss', 'id' => 42, 'type' => 'User']);

        self::assertEquals(new UserDto('debuss', 42), $this->github->user('debuss'));

        $request = $this->http->lastRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.github.test/users/debuss', (string) $request->getUri());
        self::assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
        self::assertSame('application/vnd.github+json', $request->getHeaderLine('Accept'));
    }

    public function testEncodesPathParameters(): void
    {
        $this->http->queueJson(['login' => 'a/b', 'id' => 1]);

        $this->github->user('a/b c');

        self::assertSame('/users/a%2Fb%20c', $this->http->lastRequest()->getUri()->getPath());
    }

    public function testReturnsAttributeDrivesTheDecodedType(): void
    {
        $this->http->queueJson([['name' => 'postino', 'stars' => 3, 'fork' => false]]);

        self::assertEquals([new RepoDto('postino', 3)], $this->github->repos('debuss'));
        self::assertSame('', $this->http->lastRequest()->getUri()->getQuery(), 'omitted optional parameters are null, so not sent');
    }

    public function testSendsQueryParameters(): void
    {
        $this->http->queueJson([]);

        self::assertSame([], $this->github->repos('debuss', 100, Sort::FullName));
        self::assertSame('per_page=100&sort=full_name', $this->http->lastRequest()->getUri()->getQuery());
    }

    public function testSendsAnEncodedBody(): void
    {
        $this->http->queueJson(['number' => 7, 'title' => 'Bug'], 201);

        $issue = $this->github->createIssue('debuss', 'postino', new NewIssue('Bug', 'Details', ['bug']));

        self::assertEquals(new IssueDto(7, 'Bug'), $issue);
        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.github.test/repos/debuss/postino/issues', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"title":"Bug","body":"Details","labels":["bug"]}', (string) $request->getBody());
    }

    public function testPatchWithAnArrayBody(): void
    {
        $this->http->queueJson(['number' => 7, 'title' => 'Renamed']);

        $this->github->updateIssue('debuss', 'postino', 7, ['title' => 'Renamed']);

        $request = $this->http->lastRequest();
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('/repos/debuss/postino/issues/7', $request->getUri()->getPath());
        self::assertSame('{"title":"Renamed"}', (string) $request->getBody());
    }

    public function testVoidMethodsIgnoreTheBody(): void
    {
        $this->http->queue(200, 'not json at all');
        $this->http->queue(204);

        $this->github->star('debuss', 'postino');
        $this->github->unstar('debuss', 'postino');

        self::assertSame(['PUT', 'DELETE'], array_map(static fn(RequestInterface $r): string => $r->getMethod(), $this->http->requests()));
    }

    public function testVoidMethodsStillCheckTheStatus(): void
    {
        $this->http->queue(500);

        $this->expectException(ServerException::class);

        $this->github->star('debuss', 'postino');
    }

    public function testNeverMethodsThrowOnErrors(): void
    {
        $this->http->queue(503);

        $this->expectException(ServerException::class);

        $this->github->fail();
    }

    public function testNeverMethodsThrowWhenTheServerSucceeds(): void
    {
        $this->http->queue(200);

        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage(GithubClientInterface::class . '::fail() is declared never, but GET https://api.github.test/fail answered with status 200.');

        $this->github->fail();
    }

    public function testResponseInterfaceIsReturnedRawWithoutStatusCheck(): void
    {
        $this->http->queue(404, '{"message":"Not Found"}');
        $this->http->queue(200);
        $this->http->queue(204, '', ['Allow' => 'GET, HEAD']);

        $response = $this->github->rawUser('nobody');
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"message":"Not Found"}', (string) $response->getBody());

        self::assertSame(200, $this->github->userExists('debuss')->getStatusCode());
        self::assertSame('HEAD', $this->http->lastRequest()->getMethod());

        self::assertSame('GET, HEAD', $this->github->options()->getHeaderLine('Allow'));
        self::assertSame('OPTIONS', $this->http->lastRequest()->getMethod());
    }

    public function testClientErrorsThrowAClientException(): void
    {
        $this->http->queue(404, '{"message":"Not Found"}');

        try {
            $this->github->user('nobody');
            self::fail('A ClientException was expected.');
        } catch (ClientException $e) {
            self::assertInstanceOf(PostinoException::class, $e);
            self::assertSame('GET https://api.github.test/users/nobody failed with status 404 Not Found', $e->getMessage());
            self::assertSame($this->http->lastRequest(), $e->getRequest());
            self::assertSame('{"message":"Not Found"}', (string) $e->getResponse()->getBody());
        }
    }

    public function testServerErrorsThrowAServerException(): void
    {
        $this->http->queue(502);

        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('GET https://api.github.test/users/debuss failed with status 502 Bad Gateway');

        $this->github->user('debuss');
    }

    public function testNullableReturnTypeGivesNullForAnEmptyBody(): void
    {
        $this->http->queue(204);
        $this->http->queue(200, "  \n");
        $this->http->queue(200, 'null');

        self::assertNull($this->github->findUser('debuss'));
        self::assertNull($this->github->findUser('debuss'));
        self::assertNull($this->github->findUser('debuss'));
    }

    public function testNonNullableReturnTypeFailsOnAnEmptyBody(): void
    {
        $this->http->queue(204);

        $this->expectException(DecodingFailed::class);

        $this->github->user('debuss');
    }

    public function testHeaderPrecedence(): void
    {
        $this->http->queueJson([])->queueJson([])->queueJson(['login' => 'debuss', 'id' => 1]);

        $this->github->meta();
        $method = $this->http->lastRequest();
        $this->github->meta('param');
        $param = $this->http->lastRequest();
        $this->github->user('debuss');
        $interface = $this->http->lastRequest();

        self::assertSame('method', $method->getHeaderLine('X-Layer'));
        self::assertSame('yes', $method->getHeaderLine('X-Method'));
        self::assertSame('param', $param->getHeaderLine('X-Layer'));
        self::assertSame('interface', $interface->getHeaderLine('X-Layer'));
        self::assertSame('Bearer secret', $interface->getHeaderLine('Authorization'));
    }

    public function testDefaultJsonDecoderHandlesScalarsAndArrays(): void
    {
        $github = $this->client();
        $this->http->queueJson(['rate' => ['limit' => 60]])->queueJson('Keep it logically awesome.')->queueJson([1, 2, 3]);

        self::assertSame(['rate' => ['limit' => 60]], $github->rateLimit());
        self::assertSame('Keep it logically awesome.', $github->zen());
        self::assertSame([1, 2, 3], $github->numbers());
    }

    public function testDefaultJsonDecoderAsksForAHydratingDecoderForClasses(): void
    {
        $github = $this->client();
        $this->http->queueJson(['login' => 'debuss', 'id' => 1]);

        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage('ValinorResponseDecoder');

        $github->user('debuss');
    }

    protected function client(?ResponseDecoder $decoder = null): GithubClientInterface
    {
        $psr17 = new Psr17Factory();
        $factory = new ClientFactory(
            $this->http,
            $psr17,
            $psr17,
            decoder: $decoder,
            loader: $this->loader(),
            generator: new ClientGenerator(new ClassNamer($this->generatedNamespace())),
        );

        return $factory->create(GithubClientInterface::class, 'https://api.github.test/', [
            'Authorization' => 'Bearer secret',
            'X-Layer' => 'factory',
        ]);
    }
}
