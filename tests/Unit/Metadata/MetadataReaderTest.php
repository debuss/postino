<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Metadata;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Attribute\Body;
use Postino\Attribute\Field;
use Postino\Attribute\Header;
use Postino\Attribute\HeaderMap;
use Postino\Attribute\Part;
use Postino\Attribute\Path;
use Postino\Attribute\Query;
use Postino\Attribute\QueryMap;
use Postino\Exception\InvalidClientDefinition;
use Postino\Metadata\MetadataReader;
use Postino\Metadata\ParamMetadata;
use Postino\Tests\Fixtures\Configured\ConfiguredClientInterface;
use Postino\Tests\Fixtures\Configured\NotFoundErrorDecoder;
use Postino\Tests\Fixtures\Dto\RepoDto;
use Postino\Tests\Fixtures\FormsClientInterface;
use Postino\Tests\Fixtures\GithubClientInterface;
use Postino\Tests\Fixtures\InheritingClientInterface;
use Postino\Tests\Fixtures\Invalid;
use Postino\Tests\Fixtures\NotAnInterface;
use Postino\Tests\Fixtures\RequestRulesClientInterface;
use Postino\Tests\Fixtures\SignaturesClientInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(MetadataReader::class)]
final class MetadataReaderTest extends TestCase
{
    private MetadataReader $reader;

    protected function setUp(): void
    {
        $this->reader = new MetadataReader();
    }

    public function testReadsVerbPathAndInterfaceHeaders(): void
    {
        $client = $this->reader->read(GithubClientInterface::class);

        self::assertSame(GithubClientInterface::class, $client->interface);
        self::assertSame(['Accept' => 'application/vnd.github+json', 'X-Layer' => 'interface'], $client->headers);

        $user = $client->method('user');
        self::assertSame('user', $user->name);
        self::assertSame('GET', $user->verb);
        self::assertSame('/users/{user}', $user->path);
        self::assertSame([], $user->headers);

        $verbs = [];
        foreach ($client->methods as $name => $method) {
            $verbs[$name] = $method->verb;
        }
        self::assertSame('HEAD', $verbs['userExists']);
        self::assertSame('POST', $verbs['createIssue']);
        self::assertSame('PATCH', $verbs['updateIssue']);
        self::assertSame('PUT', $verbs['star']);
        self::assertSame('DELETE', $verbs['unstar']);
        self::assertSame('OPTIONS', $verbs['options']);
    }

    public function testReadsParametersByPosition(): void
    {
        $repos = $this->reader->read(GithubClientInterface::class)->method('repos');

        self::assertEquals(
            [
                0 => new ParamMetadata(Path::class, 'user', 0, false),
                1 => new ParamMetadata(Query::class, 'per_page', 1, true),
                2 => new ParamMetadata(Query::class, 'sort', 2, true),
            ],
            $repos->params,
        );

        $issue = $this->reader->read(GithubClientInterface::class)->method('createIssue');
        self::assertSame(Body::class, $issue->params[2]->kind);
    }

    public function testParameterNameDefaultsToThePhpNameAndCanBeOverridden(): void
    {
        $client = $this->reader->read(RequestRulesClientInterface::class);

        self::assertSame('item_id', $client->method('renamedPath')->params[0]->name);
        self::assertSame('id', $client->method('renamedPath')->params[1]->name);
        self::assertSame('q', $client->method('query')->params[0]->name);
        self::assertSame('per-page', $client->method('query')->params[1]->name);
        self::assertSame(Header::class, $client->method('headers')->params[0]->kind);
        self::assertSame('X-Layer', $client->method('headers')->params[0]->name);
    }

    public function testReadsMethodHeaders(): void
    {
        $meta = $this->reader->read(GithubClientInterface::class)->method('meta');

        self::assertSame(['X-Layer' => 'method', 'X-Method' => 'yes'], $meta->headers);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function returnTypes(): iterable
    {
        yield 'class' => ['user', 'Postino\Tests\Fixtures\Dto\UserDto', false];
        yield 'nullable class' => ['findUser', '?Postino\Tests\Fixtures\Dto\UserDto', true];
        yield 'response' => ['rawUser', ResponseInterface::class, false];
        yield '#[Returns]' => ['repos', 'list<' . RepoDto::class . '>', false];
        yield 'plain array' => ['rateLimit', 'array', false];
        yield 'scalar' => ['zen', 'string', false];
        yield 'void' => ['star', 'void', false];
        yield 'never' => ['fail', 'never', false];
    }

    #[DataProvider('returnTypes')]
    public function testResolvesReturnTypes(string $method, string $type, bool $nullable): void
    {
        $metadata = $this->reader->read(GithubClientInterface::class)->method($method);

        self::assertSame($type, $metadata->returnType);
        self::assertSame($nullable, $metadata->nullable);
    }

    public function testUndeclaredReturnTypeIsMixed(): void
    {
        $untyped = $this->reader->read(SignaturesClientInterface::class)->method('untyped');

        self::assertSame('mixed', $untyped->returnType);
        self::assertTrue($untyped->nullable);
    }

    public function testNullableUnionWithASingleTypeIsAllowed(): void
    {
        $search = $this->reader->read(SignaturesClientInterface::class)->method('search');

        self::assertSame('?Postino\Tests\Fixtures\Dto\UserDto', $search->returnType);
    }

    public function testIncludesMethodsOfParentInterfaces(): void
    {
        $client = $this->reader->read(InheritingClientInterface::class);

        self::assertSame(['pong', 'ping'], array_keys($client->methods));
    }

    public function testUnknownMethodIsRejected(): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage(GithubClientInterface::class . '::nope() is not a client method.');

        $this->reader->read(GithubClientInterface::class)->method('nope');
    }

    public function testRejectsAClass(): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage(NotAnInterface::class . ' is not an interface.');

        $this->reader->read(NotAnInterface::class);
    }

    public function testRejectsAMissingInterface(): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage('App\Missing does not exist.');

        // @phpstan-ignore argument.type (deliberately wrong input)
        $this->reader->read('App\Missing');
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function invalidDefinitions(): iterable
    {
        yield 'method without HTTP attribute' => [
            Invalid\MissingHttpAttributeInterface::class,
            Invalid\MissingHttpAttributeInterface::class . '::user() must have exactly one HTTP method attribute (#[Get], #[Post]...), 0 found.',
        ];
        yield 'method with two HTTP attributes' => [
            Invalid\TwoHttpAttributesInterface::class,
            Invalid\TwoHttpAttributesInterface::class . '::users() must have exactly one HTTP method attribute (#[Get], #[Post]...), 2 found.',
        ];
        yield 'parameter without attribute' => [
            Invalid\ParamWithoutAttributeInterface::class,
            Invalid\ParamWithoutAttributeInterface::class . '::users(): parameter $filter must have exactly one Postino parameter attribute (#[Path], #[Query], #[Header], #[Body]...), 0 found.',
        ];
        yield 'parameter with two attributes' => [
            Invalid\TwoParamAttributesInterface::class,
            Invalid\TwoParamAttributesInterface::class . '::users(): parameter $filter must have exactly one Postino parameter attribute (#[Path], #[Query], #[Header], #[Body]...), 2 found.',
        ];
        yield 'placeholder without #[Path]' => [
            Invalid\UnknownPlaceholderInterface::class,
            Invalid\UnknownPlaceholderInterface::class . '::repo(): the placeholder {repo} in "/users/{user}/repos/{repo}" has no matching #[Path] parameter.',
        ];
        yield '#[Path] without placeholder' => [
            Invalid\PathWithoutPlaceholderInterface::class,
            Invalid\PathWithoutPlaceholderInterface::class . '::user(): parameter $user is a #[Path] but "/users" has no {user} placeholder.',
        ];
        yield 'two #[Path] for one placeholder' => [
            Invalid\DuplicatePathInterface::class,
            Invalid\DuplicatePathInterface::class . '::user(): parameter $login binds the placeholder {user}, which is already bound by another #[Path].',
        ];
        yield 'nullable #[Path]' => [
            Invalid\NullablePathInterface::class,
            Invalid\NullablePathInterface::class . '::user(): parameter $user is a #[Path] and cannot be nullable.',
        ];
        yield 'relative path' => [
            Invalid\RelativePathInterface::class,
            Invalid\RelativePathInterface::class . '::users(): the path "users" must start with "/".',
        ];
        yield 'two #[Body]' => [
            Invalid\TwoBodiesInterface::class,
            Invalid\TwoBodiesInterface::class . '::create(): parameter $second is a second #[Body]; only one is allowed.',
        ];
        yield '#[Body] on GET' => [
            Invalid\BodyOnGetInterface::class,
            Invalid\BodyOnGetInterface::class . '::search(): parameter $criteria: #[Body] is not allowed on a GET request.',
        ];
        yield '#[Body] on HEAD' => [
            Invalid\BodyOnHeadInterface::class,
            Invalid\BodyOnHeadInterface::class . '::exists(): parameter $criteria: #[Body] is not allowed on a HEAD request.',
        ];
        yield 'union return type' => [
            Invalid\UnionReturnInterface::class,
            Invalid\UnionReturnInterface::class . '::users(): the return type string|int is not supported; union and intersection types are not allowed (except T|null).',
        ];
        yield 'union return type with null' => [
            Invalid\UnionWithNullReturnInterface::class,
            Invalid\UnionWithNullReturnInterface::class . '::users(): the return type string|int|null is not supported',
        ];
        yield 'intersection return type' => [
            Invalid\IntersectionReturnInterface::class,
            Invalid\IntersectionReturnInterface::class . '::users(): the return type Countable&Traversable is not supported',
        ];
        yield 'static method' => [
            Invalid\StaticMethodInterface::class,
            Invalid\StaticMethodInterface::class . '::users(): static methods are not allowed on a client interface.',
        ];
        yield 'empty #[Returns]' => [
            Invalid\EmptyReturnsInterface::class,
            Invalid\EmptyReturnsInterface::class . '::users(): #[Returns] needs a non-empty type.',
        ];
        yield '#[Field] without #[FormUrlEncoded]' => [
            Invalid\FieldWithoutFormInterface::class,
            Invalid\FieldWithoutFormInterface::class . '::login(): parameter $username is a #[Field], the method needs #[FormUrlEncoded].',
        ];
        yield '#[Part] without #[Multipart]' => [
            Invalid\PartWithoutMultipartInterface::class,
            Invalid\PartWithoutMultipartInterface::class . '::upload(): parameter $file is a #[Part], the method needs #[Multipart].',
        ];
        yield '#[FormUrlEncoded] and #[Multipart]' => [
            Invalid\FormAndMultipartInterface::class,
            Invalid\FormAndMultipartInterface::class . '::login() cannot be both #[FormUrlEncoded] and #[Multipart].',
        ];
        yield '#[FormUrlEncoded] on GET' => [
            Invalid\FormOnGetInterface::class,
            Invalid\FormOnGetInterface::class . '::login(): #[FormUrlEncoded] is not allowed on a GET request.',
        ];
        yield '#[Multipart] on HEAD' => [
            Invalid\MultipartOnHeadInterface::class,
            Invalid\MultipartOnHeadInterface::class . '::upload(): #[Multipart] is not allowed on a HEAD request.',
        ];
        yield '#[Body] on a form' => [
            Invalid\BodyOnFormInterface::class,
            Invalid\BodyOnFormInterface::class . '::login(): parameter $body: #[Body] is not allowed on a #[FormUrlEncoded] method.',
        ];
        yield 'form without field' => [
            Invalid\FormWithoutFieldInterface::class,
            Invalid\FormWithoutFieldInterface::class . '::login() is #[FormUrlEncoded] but has no #[Field] parameter.',
        ];
        yield 'multipart without part' => [
            Invalid\MultipartWithoutPartInterface::class,
            Invalid\MultipartWithoutPartInterface::class . '::upload() is #[Multipart] but has no #[Part] parameter.',
        ];
        yield '#[QueryMap] not an array' => [
            Invalid\QueryMapNotArrayInterface::class,
            Invalid\QueryMapNotArrayInterface::class . '::search(): parameter $filters is a #[QueryMap] and must accept an array.',
        ];
        yield '#[HttpClient] with an empty base URL' => [
            Invalid\EmptyBaseUrlInterface::class,
            Invalid\EmptyBaseUrlInterface::class . ': #[HttpClient] has an empty base URL.',
        ];
        yield '#[HttpClient] with an invalid error decoder' => [
            Invalid\BadErrorDecoderInterface::class,
            Invalid\BadErrorDecoderInterface::class . ': the error decoder stdClass of #[HttpClient] is not a class implementing Postino\Codec\ErrorDecoder.',
        ];
    }

    public function testReadsFormsMultipartAndMaps(): void
    {
        $client = $this->reader->read(FormsClientInterface::class);

        self::assertTrue($client->method('login')->formUrlEncoded);
        self::assertFalse($client->method('login')->multipart);
        self::assertEquals(new ParamMetadata(Field::class, 'pass word', 1, true), $client->method('login')->params[1]);
        self::assertTrue($client->method('upload')->multipart);
        self::assertEquals(
            new ParamMetadata(Part::class, 'document', 0, true, 'report.csv', 'text/csv'),
            $client->method('uploadNamed')->params[0],
        );
        self::assertSame(QueryMap::class, $client->method('search')->params[1]->kind);
        self::assertSame(HeaderMap::class, $client->method('headers')->params[0]->kind);
        self::assertSame(HeaderMap::class, $client->method('untypedHeaders')->params[0]->kind);
        self::assertFalse($client->method('search')->formUrlEncoded);
    }

    public function testReadsHttpClient(): void
    {
        $configured = $this->reader->read(ConfiguredClientInterface::class);
        $unconfigured = $this->reader->read(GithubClientInterface::class);

        self::assertSame('https://configured.test/v1', $configured->baseUrl);
        self::assertSame(NotFoundErrorDecoder::class, $configured->errorDecoder);
        self::assertNull($unconfigured->baseUrl);
        self::assertNull($unconfigured->errorDecoder);
    }

    /**
     * @param class-string $interface
     */
    #[DataProvider('invalidDefinitions')]
    public function testRejectsInvalidDefinitions(string $interface, string $message): void
    {
        $this->expectException(InvalidClientDefinition::class);
        $this->expectExceptionMessage($message);

        $this->reader->read($interface);
    }
}
