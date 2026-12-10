<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Codec;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Codec\JsonResponseDecoder;
use Postino\Codec\ValinorResponseDecoder;
use Postino\Exception\DecodingFailed;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\Dto\UserDto;

#[CoversClass(JsonResponseDecoder::class)]
final class JsonResponseDecoderTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function decodable(): iterable
    {
        yield 'mixed object' => ['mixed', '{"a":1}', ['a' => 1]];
        yield 'mixed null' => ['mixed', 'null', null];
        yield 'null' => ['null', 'null', null];
        yield 'int' => ['int', '42', 42];
        yield 'float' => ['float', '1.5', 1.5];
        yield 'float from int' => ['float', '2', 2.0];
        yield 'string' => ['string', '"hello"', 'hello'];
        yield 'bool' => ['bool', 'false', false];
        yield 'true' => ['true', 'true', true];
        yield 'false' => ['false', 'false', false];
        yield 'array (object)' => ['array', '{"a":{"b":2}}', ['a' => ['b' => 2]]];
        yield 'array (list)' => ['array', '[1,2]', [1, 2]];
        yield 'iterable' => ['iterable', '[1]', [1]];
        yield 'list' => ['list', '["a"]', ['a']];
        yield 'nullable with ?' => ['?int', 'null', null];
        yield 'nullable with |null' => ['int|null', 'null', null];
        yield 'nullable with null|' => ['null|string', '"x"', 'x'];
        yield 'nullable with value' => ['?array', '[]', []];
        yield 'case insensitive' => ['Int', '1', 1];
        yield 'list<int>' => ['list<int>', '[1,2]', [1, 2]];
        yield 'array<string, mixed>' => ['array<string, mixed>', '{"a":[1]}', ['a' => [1]]];
        yield 'nested generics' => ['list<array<string, non-empty-string>>', '[{"a":"b"}]', [['a' => 'b']]];
        yield 'non-empty-list<int>' => ['non-empty-list<int>', '[1]', [1]];
    }

    #[DataProvider('decodable')]
    public function testDecodes(string $type, string $body, mixed $expected): void
    {
        self::assertSame($expected, (new JsonResponseDecoder())->decode(new Response(200, [], $body), $type));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mismatches(): iterable
    {
        yield 'int' => ['int', '"42"'];
        yield 'string' => ['string', '42'];
        yield 'bool' => ['bool', '1'];
        yield 'float' => ['float', '"1.5"'];
        yield 'array' => ['array', '"x"'];
        yield 'list' => ['list', '{"a":1}'];
        yield 'null' => ['null', '1'];
        yield 'true' => ['true', 'false'];
        yield 'not nullable' => ['int', 'null'];
        yield 'list<int>' => ['list<int>', '{"a":1}'];
        yield 'array<int>' => ['array<int>', '1'];
        yield 'non-empty-array<int>' => ['non-empty-array<int>', '[]'];
    }

    #[DataProvider('mismatches')]
    public function testRejectsBodiesThatDoNotMatchTheType(string $type, string $body): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage(sprintf('The response body does not match the type "%s"', $type));

        (new JsonResponseDecoder())->decode(new Response(200, [], $body), $type);
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage('Cannot decode the response body as JSON (expected "array"): Syntax error.');

        (new JsonResponseDecoder())->decode(new Response(200, [], '{nope'), 'array');
    }

    public function testRejectsAnEmptyBody(): void
    {
        $this->expectException(DecodingFailed::class);

        (new JsonResponseDecoder())->decode(new Response(204), 'array');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function classTypes(): iterable
    {
        yield 'class' => [UserDto::class];
        yield 'nullable class' => ['?' . UserDto::class];
        yield 'enum' => [Sort::class];
        yield 'list of classes' => ['list<' . UserDto::class . '>'];
        yield 'map of classes' => ['array<string, ' . UserDto::class . '>'];
    }

    #[DataProvider('classTypes')]
    public function testTellsToPlugAHydratingDecoderForClassTypes(string $type): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage(sprintf(
            'Cannot decode the response into "%s": %s only produces scalars and arrays. Configure a hydrating decoder, e.g. new ClientFactory(..., decoder: new %s()).',
            $type,
            JsonResponseDecoder::class,
            substr(ValinorResponseDecoder::class, strrpos(ValinorResponseDecoder::class, '\\') + 1),
        ));

        (new JsonResponseDecoder())->decode(new Response(200, [], '{"login":"debuss","id":1}'), $type);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedTypes(): iterable
    {
        yield 'unknown class' => ['App\Missing'];
        yield 'union' => ['int|string'];
        yield 'object' => ['object'];
        yield 'shape' => ['array{a: int}'];
        yield 'unknown inner type' => ['list<Missing>'];
    }

    #[DataProvider('unsupportedTypes')]
    public function testRejectsUnsupportedTypes(string $type): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage(sprintf('Cannot decode the response into "%s": unsupported type', $type));

        (new JsonResponseDecoder())->decode(new Response(200, [], '1'), $type);
    }
}
