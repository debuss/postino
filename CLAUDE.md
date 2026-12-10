# Postino — declarative HTTP clients for PHP

Postino turns a PHP interface annotated with attributes into a working HTTP client,
like OpenFeign / Retrofit in the Java world. The developer writes only the interface;
Postino generates the implementation and wires it to any PSR-18 client.

```php
interface GithubClientInterface
{
    #[Get('/users/{user}')]
    public function user(#[Path] string $user): UserDto;

    #[Get('/users/{user}/repos')]
    #[Returns('list<RepoDto>')]
    public function repos(#[Path] string $user, #[Query] ?int $per_page = null): array;

    #[Post('/repos/{owner}/{repo}/issues')]
    public function createIssue(#[Path] string $owner, #[Path] string $repo, #[Body] NewIssue $issue): IssueDto;
}

$github = $factory->create(GithubClientInterface::class, 'https://api.github.com', [
    'Authorization' => 'Bearer ' . $token,
]);

$user = $github->user('debuss'); // UserDto, already hydrated
```

- Package: `debuss-a/postino` (Packagist vendor `debuss-a`) — repo `github.com/debuss/postino` — license MIT
- Root namespace: `Postino\` (PSR-4, `src/`) — tests in `Postino\Tests\` (`tests/`)
- Author: debuss — Kosmonaft.dev

## Goals and non-goals

- **Framework-agnostic.** Runtime dependencies are PSR interfaces only (psr/http-client,
  psr/http-factory, psr/http-message, psr/container — the latter for `ClientContainer`)
  plus `nette/php-generator`.
  No Guzzle, no Symfony, no Laravel in `require`. Anything else goes in `suggest`.
- **Typed.** Return types drive response decoding; DTO hydration is delegated to a
  pluggable `ResponseDecoder` (Valinor adapter provided, Valinor only in `suggest`).
- **Fast in production.** Generated classes can be cached as real files so opcache
  handles them; `eval` is available for dev/tests/long-running workers.
- **Small and readable.** This is also a portfolio piece: clean code over cleverness.
- Non-goals for now: async/promises, retries, caching, rate limiting (users decorate
  their PSR-18 client for that), OpenAPI generation.

## Tech constraints

- PHP `^8.2`. `declare(strict_types=1);` in every file.
- Classes `final` by default, `readonly` where it fits. No static state except
  pure helpers.
- Code style: PER Coding Style 2.0.
- PHPStan level `max` must pass on `src/` (tests at least level 6). Use generics
  (`@template T of object`, `@param class-string<T>`, `@return T`) so that
  `$factory->create(Foo::class, ...)` is typed as `Foo` for users.
- PHPUnit 11. Dev deps: `phpunit/phpunit`, `phpstan/phpstan`, `nyholm/psr7`,
  `cuyz/valinor`. Tests use a hand-written fake PSR-18 client that records requests
  and returns queued responses — no network.
- Composer scripts: `composer test`, `composer stan`, `composer check` (both).

## Architecture

```
src/
  Attribute/
    HttpMethod.php        abstract: string $path, abstract verb(): string
    Get, Post, Put, Patch, Delete, Head, Options   (#[Attribute(TARGET_METHOD)] each)
    Param.php             abstract: ?string $name = null
    Path, Query, Header, Body, Field, QueryMap, HeaderMap   (#[Attribute(TARGET_PARAMETER)] each)
    Part.php              Param + ?filename, ?contentType
    FormUrlEncoded, Multipart                       (TARGET_METHOD markers)
    Headers.php           array<string,string>, TARGET_CLASS|TARGET_METHOD, static headers
    Returns.php           string $type, e.g. 'list<RepoDto>' (needed when return type is array)
    HttpClient.php        TARGET_CLASS: ?baseUrl, ?errorDecoder (class-string<ErrorDecoder>)
  Metadata/
    MethodMetadata.php    verb, path, params (position => ParamMetadata), headers, returnType
    ParamMetadata.php     kind (class-string<Param>), name, position, nullable
    ClientMetadata.php    interface name, headers, array<string, MethodMetadata>
    MetadataReader.php    Reflection -> ClientMetadata, with validation (see below)
  Generator/
    ClientGenerator.php   interface -> PHP source of the implementation (nette/php-generator)
    ClassNamer.php        interface FQCN -> generated FQCN (suffix kept when the short name is reserved)
    Compiler.php          build step: scans directories (PhpToken), generates one file per client
                          interface for Composer's classmap, removes its stale files
  Loader/
    ClassLoader.php       interface: load(string $class, string $interface, Closure(): string $source): void
                          (lazy source: a fresh file cache skips generation entirely)
    EvalLoader.php
    FileCacheLoader.php   one file per class, atomic write (tmp + rename), regenerates when
                          the interface file is newer than the cached file
  Runtime/
    Invoker.php           builds the PSR-7 request, sends it, checks status, decodes
    RequestBuilder.php    path placeholders, query, headers, body
  Codec/
    BodyEncoder.php       interface: encode(mixed): array{string $contentType, string $body}
    JsonBodyEncoder.php   default (JSON_THROW_ON_ERROR; objects via public props / JsonSerializable)
    ResponseDecoder.php   interface: decode(ResponseInterface, string $type): mixed
    JsonResponseDecoder.php  default: scalars, array, mixed, null/void; throws a clear
                          exception for class types telling the user to plug a hydrating decoder
    ValinorResponseDecoder.php  adapter for cuyz/valinor (TreeMapper), supports 'list<Foo>' etc.
    ErrorDecoder.php      interface: decode(string $method, request, response): Throwable (Feign's)
    DefaultErrorDecoder.php  ClientException / ServerException
  Container/
    ClientContainer.php   PSR-11: creates once any #[HttpClient] interface or one given a base URL;
                          error decoders resolved from an optional PSR-11 container
  Console/
    Application.php       @internal, no dependency: `postino generate [--namespace=] <dir>... <out>`
                          (bin/postino finds the autoloader via $_composer_autoload_path)
  Exception/
    PostinoException.php          interface, implemented by all exceptions below
    InvalidClientDefinition.php   bad interface (missing attribute, unknown placeholder...)
    HttpException.php             abstract, holds request + response
    ClientException.php (4xx), ServerException.php (5xx)
    DecodingFailed.php
    InvalidArgument.php           bad runtime value (array to #[Path], unencodable body...)
    LoadingFailed.php             cache/output dir not writable, loader did not define the class
    ClientNotFound.php            ClientContainer: NotFoundExceptionInterface
    ClientCreationFailed.php      ClientContainer: ContainerExceptionInterface, wraps the cause
  ClientFactory.php       entry point, see below
```

### Generated code

The generated class is deliberately dumb: it copies each method signature from the
interface and delegates to the `Invoker`. All logic lives in normal, tested classes.

```php
namespace Postino\Generated\App\Clients;

final class GithubClient implements \App\Clients\GithubClientInterface
{
    public function __construct(private \Postino\Runtime\Invoker $invoker) {}

    public function user(string $user): \App\Dto\UserDto
    {
        return $this->invoker->invoke('user', [$user]);
    }
}
```

- Naming: `Postino\Generated\` + interface FQCN, with a trailing `Interface` suffix stripped.
  (The docs recommend the `FooInterface` naming for client interfaces, PSR style.)
- Use `Nette\PhpGenerator\Method::from([$interface, $name])` to copy signatures (types,
  unions, nullables, defaults, variadics, by-ref), then strip attributes from the method
  and its parameters, then set the body.
- Pass arguments as an explicit array built from parameter names. **Never use
  `func_get_args()`**: it drops optional parameters that were not passed.
- `void` and `never` return types: no `return` in the body.

### ClientFactory

```php
final class ClientFactory
{
    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?ResponseDecoder $decoder = null,     // default JsonResponseDecoder
        ?BodyEncoder $encoder = null,         // default JsonBodyEncoder
        ?ClassLoader $loader = null,          // default EvalLoader
        ?MetadataReader $reader = null,
        ?ClientGenerator $generator = null,
    ) {}

    /** @template T of object @param class-string<T> $interface @return T */
    public function create(string $interface, string $baseUrl, array $headers = []): object;
}
```

- Reflection + generation happen at most once per interface per process (metadata
  memoized in the factory). `class_exists($generated)` **with autoload**, so classes
  generated at build time (classmap) are used before the loader.
- `create()` throws `InvalidClientDefinition` if `$interface` is not an interface.

### Request building rules

- URL = `rtrim(baseUrl, '/')` + path (path must start with `/`).
- `#[Path]`: replaces `{name}`, value `rawurlencode`d. Accepts scalars, `Stringable`,
  backed enums.
- `#[Query]`: `null` values are omitted. Arrays allowed (`http_build_query`, RFC 3986).
  Backed enums use their value, bools become `true`/`false` strings.
- `#[Header]`: `null` omitted. Header precedence: factory headers < interface `#[Headers]`
  < method `#[Headers]` < `#[Header]` params.
- `#[Body]`: at most one per method, encoded by the `BodyEncoder`, which sets
  `Content-Type` unless a header already set it. Not allowed on GET/HEAD.
- `#[QueryMap]` / `#[HeaderMap]`: array (or Traversable) with non-empty string keys; null map
  or entries omitted; applied in parameter order with the `#[Query]` / `#[Header]` params.
- `#[FormUrlEncoded]` + `#[Field]`: `http_build_query` RFC 1738 body, `#[Query]` value rules,
  Content-Type `application/x-www-form-urlencoded` unless a header set it.
- `#[Multipart]` + `#[Part]`: body built in memory, random boundary `postino-<32 hex>`,
  Content-Type always set. StreamInterface / SplFileInfo = file part (filename from the
  attribute, the file, else the part name; `application/octet-stream`); scalars = text part;
  a list = one part per item. Names escaped like browsers (`"` CR LF → %22 %0D %0A).
- Query/field arrays: null items dropped, lists reindexed.
- Parameter `name` defaults to the PHP parameter name.

### Response rules

- Status >= 400: throw what the `ErrorDecoder` returns — `create()` argument, else
  `#[HttpClient(errorDecoder)]` (created without arguments), else the factory's, default
  `ClientException` (4xx) / `ServerException` (5xx), both exposing `getRequest()` /
  `getResponse()`, message includes method, URL and status.
- Base URL: `create()` argument, else `#[HttpClient(baseUrl)]`, else InvalidClientDefinition.
- Return type resolution, in order:
  1. `void` → `null` (body ignored); `never` → `DecodingFailed` on a successful status
  2. `Psr\Http\Message\ResponseInterface` → raw response, **no** status check
  3. `#[Returns('...')]` present → that type string passed to the decoder
  4. otherwise the declared return type (nullable allowed; empty body + nullable → `null`)
- `array` return type without `#[Returns]` is allowed and decodes to a plain array.

### Validation (MetadataReader → InvalidClientDefinition)

Fail early, at generation time, with messages naming `Interface::method()` and the parameter:

- method without an HTTP attribute, or with more than one
- parameter without a Postino parameter attribute
- `{placeholder}` without a matching `#[Path]`, or `#[Path]` without a placeholder
- more than one `#[Body]`, or `#[Body]` on GET/HEAD
- union / intersection return types (except `T|null`)
- static methods on the interface
- `#[Field]` without `#[FormUrlEncoded]`, `#[Part]` without `#[Multipart]`, both markers,
  a marker on GET/HEAD or with `#[Body]`, a marker without field/part
- `#[QueryMap]` / `#[HeaderMap]` whose type cannot be an array
- `#[HttpClient]` with an empty base URL or an error decoder not implementing ErrorDecoder

## Current status

M1 to M4 are done (0.1.0 released with M1 and M2; M3 and M4 on branch feat/m3-m4). M3/M4 were
verified against httpbin.org (form, multipart file + text, query and header maps) and with the
build step in a Composer project (classmap, ClientContainer, no runtime generation).
M1 and M2 were verified: `composer check` is green on PHP 8.2 (lowest and highest
dependencies: Valinor 1.12 and 2.x, nette/php-generator 4.1 and 4.2, psr/http-message 1.1
and 2.0) and PHP 8.5, and a smoke test against a real API (php-http/curl-client + Valinor,
EvalLoader and FileCacheLoader) works. Fixes made during verification:
- `never` methods: a successful response throws `DecodingFailed` (PHP would otherwise raise
  a TypeError, a never method cannot return); metadata keeps `never` distinct from `void`.
- `MetadataReader::read()` reports "does not exist" vs "is not an interface"; the factory
  delegates that check to it.
- `ValinorResponseDecoder` enables `allowPermissiveTypes()` by default: Valinor 1 rejects
  `mixed` (a plain `array` return type) otherwise.
- Generated methods drop the interface docblocks (relative names would resolve against the
  generated namespace).

Deliberate choices beyond the spec above: psr/container is not required until M3; extra
validations (path must start with `/`, `#[Path]` not nullable, a placeholder bound once,
one Postino attribute per parameter, non-empty `#[Returns]`);
null `#[Body]` sends no body; generated source declares strict_types; ClassNamer takes a
namespace prefix (tests isolate namespaces); the factory detects generated-name collisions
(`Foo` vs `FooInterface`); the Valinor decoder ignores superfluous keys by default.

Known limitations: `#[Returns]` needs fully-qualified class names; FileCacheLoader only
checks the interface file's mtime (not parent interfaces, not Postino upgrades); query
arrays use PHP bracket style; classes generated at build time are not checked against
their interface (regenerate on change); multipart bodies are built in memory; the
classmap directory must exist before `composer dump-autoload`.

## Milestones

- **M1 — Core.** composer.json, attributes, metadata reader + validation, generator,
  EvalLoader, Invoker/RequestBuilder, JSON encoder/decoder, exceptions, ClientFactory,
  full test suite, PHPStan max green.
- **M2 — Production & typing.** FileCacheLoader, `#[Returns]`, ValinorResponseDecoder,
  `#[Headers]` on interface/method, README (quick start, attributes reference, loaders,
  error handling, testing your code by mocking the interface), GitHub Actions CI
  (PHP 8.2 to 8.5, plus 8.2 with lowest dependencies: tests + stan), `.gitattributes` export-ignore.
- **M3 — Build step & DI.** Done: `vendor/bin/postino generate <dir>... <out>` (Compiler +
  Console\Application) for Composer's classmap; `#[HttpClient(baseUrl, errorDecoder)]`;
  `ClientContainer` (PSR-11). Not done (optional): generator emitting the request-building
  code inline (zero Reflection at runtime) — metadata is still read by Reflection.
- **M4 — Extras.** Done: `#[FormUrlEncoded]` + `#[Field]`, `#[Multipart]` + `#[Part]`,
  `#[QueryMap]` / `#[HeaderMap]`, `ErrorDecoder` (factory, per client, `#[HttpClient]`).
  Ideas: `#[FieldMap]`, `#[PartMap]`, streamed multipart bodies.

## Working rules for agents

- Run `composer check` before declaring anything done; never leave failing tests or
  PHPStan errors behind. Do not lower the PHPStan level or add baseline entries to get green.
- Every behaviour in "Request building rules", "Response rules" and "Validation" has a test.
  Tests define small client interfaces in `tests/Fixtures/`.
- Test both loaders: the same end-to-end suite runs once with `EvalLoader` and once with
  `FileCacheLoader` (temp dir, cleaned up).
- Keep public API small: anything not meant for users is `@internal`.
- Don't add runtime dependencies without updating this file and explaining why.
- Commit messages: Conventional Commits (`feat:`, `fix:`, `test:`, `docs:`, `chore:`).
