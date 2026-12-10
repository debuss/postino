# Postino

Declarative HTTP clients for PHP. Write an interface, annotate it with attributes,
and Postino generates the implementation on top of any PSR-18 client — like
OpenFeign or Retrofit in the Java world.

```php
use Postino\Attribute\{Body, Get, Path, Post, Query, Returns};

interface GithubClientInterface
{
    #[Get('/users/{user}')]
    public function user(#[Path] string $user): UserDto;

    /** @return list<RepoDto> */
    #[Get('/users/{user}/repos')]
    #[Returns('list<' . RepoDto::class . '>')]
    public function repos(#[Path] string $user, #[Query] ?int $per_page = null): array;

    #[Post('/repos/{owner}/{repo}/issues')]
    public function createIssue(#[Path] string $owner, #[Path] string $repo, #[Body] NewIssue $issue): IssueDto;
}

$github = $factory->create(GithubClientInterface::class, 'https://api.github.com', [
    'Authorization' => 'Bearer ' . $token,
]);

$user = $github->user('debuss'); // UserDto, already hydrated
```

- Framework-agnostic: runtime dependencies are PSR interfaces and `nette/php-generator`.
- Typed: the return type drives response decoding, `$factory->create(Foo::class, ...)` is typed as `Foo`.
- Fast in production: generated classes can be cached as plain PHP files for opcache.
- Fails early: an invalid interface is reported when the client is created, not when a request is sent.

## Installation

```bash
composer require debuss-a/postino
```

Postino needs a PSR-18 client and PSR-17 factories. Any implementation works, for example
`guzzlehttp/guzzle` (PSR-18 client + `GuzzleHttp\Psr7\HttpFactory`), or
`symfony/http-client` + `nyholm/psr7`. To hydrate DTOs, also install `cuyz/valinor`.

Requires PHP 8.2+.

## Quick start

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Postino\ClientFactory;
use Postino\Codec\ValinorResponseDecoder;

$psr17 = new HttpFactory();
$factory = new ClientFactory(new Client(), $psr17, $psr17, decoder: new ValinorResponseDecoder());

$github = $factory->create(GithubClientInterface::class, 'https://api.github.com');

foreach ($github->repos('debuss', per_page: 10) as $repo) {
    echo $repo->name, PHP_EOL;
}
```

Build one factory and reuse it: Reflection and code generation happen at most once per
interface per process. Naming client interfaces `FooInterface` is recommended; the
generated class is `Postino\Generated\<interface FQCN without the "Interface" suffix>`.

## Attributes

| Attribute | Target | Effect |
|---|---|---|
| `#[Get('/path')]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`, `#[Head]`, `#[Options]` | method | HTTP verb and path. Exactly one per method. The path starts with `/` and may contain `{name}` placeholders. |
| `#[Path(?name)]` | parameter | Replaces `{name}` with the `rawurlencode`d value. Scalars, `Stringable` and backed enums. Cannot be nullable. |
| `#[Query(?name)]` | parameter | Adds `name=value` to the query string (RFC 3986). `null` is omitted, arrays use `http_build_query`, backed enums send their value, bools send `true`/`false`. |
| `#[Header(?name)]` | parameter | Sends the value as a header. `null` is omitted; an array sends several values. |
| `#[Body]` | parameter | Encodes the value with the `BodyEncoder` (JSON by default) and sets `Content-Type` unless a header already did. At most one per method, not allowed on GET/HEAD. `null` sends no body. |
| `#[Headers(['Name' => 'value'])]` | interface, method | Static headers. |
| `#[Returns('type')]` | method | Type handed to the decoder instead of the declared return type, e.g. `'list<' . RepoDto::class . '>'`. |

Every parameter needs exactly one of `#[Path]`, `#[Query]`, `#[Header]`, `#[Body]`. The
`name` defaults to the PHP parameter name: `#[Query('per-page')] int $perPage`.

Header precedence, lowest first: factory headers, interface `#[Headers]`, method
`#[Headers]`, `#[Header]` parameters. Names are case-insensitive.

`#[Returns]` takes a plain string, so use fully-qualified class names; concatenating
`::class` keeps them refactoring-safe. Add a matching `@return` PHPDoc for your IDE and PHPStan.

### Return types

Resolved in this order:

1. `void`: the body is ignored, the status is still checked. `never`: an error status
   throws as usual, and a successful one throws a `DecodingFailed`.
2. `Psr\Http\Message\ResponseInterface`: the raw response, **without** status check.
3. `#[Returns('...')]`: that type is passed to the decoder.
4. The declared return type. If it is nullable and the body is empty, the method returns `null`.

A plain `array` return type without `#[Returns]` decodes to a plain PHP array. Union and
intersection return types are rejected, except `T|null`.

### Validation

`create()` throws `Postino\Exception\InvalidClientDefinition`, naming the method and the
parameter, when:

- a method has no HTTP attribute or more than one, or is static;
- a parameter has no Postino attribute (or more than one);
- a `{placeholder}` has no `#[Path]`, a `#[Path]` has no placeholder, or a `#[Path]` is nullable;
- there is more than one `#[Body]`, or a `#[Body]` on GET/HEAD;
- the path does not start with `/`;
- the return type is a union or an intersection (except `T|null`).

## Configuring the factory

```php
new ClientFactory(
    httpClient: $psr18Client,          // Psr\Http\Client\ClientInterface
    requestFactory: $psr17,            // Psr\Http\Message\RequestFactoryInterface
    streamFactory: $psr17,             // Psr\Http\Message\StreamFactoryInterface
    decoder: null,                     // ResponseDecoder, default JsonResponseDecoder
    encoder: null,                     // BodyEncoder, default JsonBodyEncoder
    loader: null,                      // ClassLoader, default EvalLoader
    reader: null,                      // MetadataReader
    generator: null,                   // ClientGenerator (e.g. to change the generated namespace)
);

$client = $factory->create(SomeClientInterface::class, 'https://api.example.com/v1', [
    'User-Agent' => 'my-app/1.0',      // sent with every request of this client
]);
```

The base URL and the method path are joined with a single `/`. Retries, caching, logging
or rate limiting are out of scope: decorate your PSR-18 client for that.

## Loaders

The generated class is made available by a `ClassLoader`:

- **`EvalLoader`** (default): generates and `eval()`s the class in every process. No
  configuration, ideal for development, tests and long-running workers (RoadRunner,
  Swoole, queue consumers), where the cost is paid once.
- **`FileCacheLoader`**: writes one PHP file per client in a directory and `require`s it,
  so opcache keeps the compiled class across requests. Use it with PHP-FPM in production.

```php
use Postino\Loader\FileCacheLoader;

$factory = new ClientFactory($http, $psr17, $psr17, loader: new FileCacheLoader(__DIR__ . '/var/cache/postino'));
```

A cached file is regenerated when the interface file is newer than it, and files are
written atomically (temporary file + `rename`), so concurrent workers never include a
partial class. If opcache runs with `opcache.validate_timestamps=0`, clear the cache
directory and reset opcache on deploy, as you would for any other cached code. Clear the
directory too after upgrading Postino.

## Error handling

All Postino exceptions implement `Postino\Exception\PostinoException`.

| Exception | When |
|---|---|
| `InvalidClientDefinition` | The interface is invalid (thrown by `create()`). |
| `ClientException` | 4xx response. |
| `ServerException` | 5xx response. |
| `DecodingFailed` | The body does not match the return type (invalid JSON, wrong type, mapping error). |
| `InvalidArgument` | An argument cannot be put in the request (e.g. an array for a `#[Path]`, an unencodable body). |
| `LoadingFailed` | `FileCacheLoader` cannot write the cache directory. |

`ClientException` and `ServerException` extend `HttpException`, which exposes
`getRequest()` and `getResponse()`; the message contains the method, URL and status:

```php
use Postino\Exception\ClientException;

try {
    $user = $github->user('nobody');
} catch (ClientException $e) {
    if ($e->getResponse()->getStatusCode() === 404) {
        $user = null;
    }
}
```

To handle statuses yourself, return `ResponseInterface`: no status check is done.
Transport errors thrown by the PSR-18 client
(`Psr\Http\Client\ClientExceptionInterface`) are not wrapped.

## Decoders

### JSON (default)

`JsonResponseDecoder` decodes JSON into scalars and arrays and checks the result against
the type: `mixed`, `bool`, `int`, `float`, `string`, `array`, `list`, `iterable`, their
nullable forms, and generic arrays like `list<int>` or `array<string, mixed>` (only the
container is checked, not each element). For a class type it throws a `DecodingFailed`
telling you to plug a hydrating decoder.

### Valinor

`ValinorResponseDecoder` hydrates DTOs, enums, lists of DTOs and anything else
[Valinor](https://github.com/CuyZ/Valinor) understands. Install it with
`composer require cuyz/valinor`.

```php
use Postino\Codec\ValinorResponseDecoder;

$factory = new ClientFactory($http, $psr17, $psr17, decoder: new ValinorResponseDecoder());
```

By default, JSON keys that your DTO does not declare are ignored (APIs usually return
more fields than you need), and permissive types such as `mixed` are accepted (a method
returning a plain `array` needs them). Pass your own mapper to configure Valinor:

```php
use CuyZ\Valinor\MapperBuilder;

$decoder = new ValinorResponseDecoder(
    (new MapperBuilder())
        ->allowSuperfluousKeys()
        ->allowPermissiveTypes()
        ->supportDateFormats('Y-m-d')
        ->mapper(),
);
```

### Your own

Implement `Postino\Codec\ResponseDecoder` (`decode(ResponseInterface $response, string $type): mixed`)
or `Postino\Codec\BodyEncoder` (`encode(mixed $value): array{string, string}`, content type and body)
and pass them to the factory.

## Testing your code

Your code depends on the interface, not on Postino, so mock the interface in your tests:

```php
final class ProfileServiceTest extends TestCase
{
    public function testShowsTheLogin(): void
    {
        $github = $this->createMock(GithubClientInterface::class);
        $github->method('user')->with('debuss')->willReturn(new UserDto('debuss', 42));

        self::assertSame('debuss', (new ProfileService($github))->login('debuss'));
    }
}
```

To test the client definition itself (paths, headers, decoding), build it with a
`ClientFactory` on top of a fake PSR-18 client that returns canned responses and records
the requests.

## License

MIT, see [LICENSE](LICENSE). Made by debuss — [Kosmonaft.dev](https://kosmonaft.dev).
