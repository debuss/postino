<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Codec;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Codec\JsonBodyEncoder;
use Postino\Exception\InvalidArgument;
use Postino\Tests\Fixtures\Dto\Comment;
use Postino\Tests\Fixtures\Dto\NewIssue;
use Postino\Tests\Fixtures\Dto\Sort;

#[CoversClass(JsonBodyEncoder::class)]
final class JsonBodyEncoderTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function values(): iterable
    {
        yield 'array' => [['a' => 1, 'b' => [true, null]], '{"a":1,"b":[true,null]}'];
        yield 'list' => [[1, 2], '[1,2]'];
        yield 'public properties' => [new NewIssue('Bug', 'It breaks', ['bug']), '{"title":"Bug","body":"It breaks","labels":["bug"]}'];
        yield 'JsonSerializable' => [new Comment('Hi'), '{"content":"Hi"}'];
        yield 'backed enum' => [Sort::FullName, '"full_name"'];
        yield 'scalar' => [42, '42'];
        yield 'float keeps its fraction' => [1.0, '1.0'];
        yield 'unescaped slashes and unicode' => ['https://ex.am/plé', '"https://ex.am/plé"'];
    }

    #[DataProvider('values')]
    public function testEncodesAsJson(mixed $value, string $json): void
    {
        self::assertSame(['application/json', $json], (new JsonBodyEncoder())->encode($value));
    }

    public function testFlagsAreConfigurable(): void
    {
        self::assertSame(['application/json', '"a\/b"'], (new JsonBodyEncoder(0))->encode('a/b'));
    }

    public function testFailsOnUnencodableValues(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Cannot encode the request body as JSON');

        (new JsonBodyEncoder())->encode("\xB1\x31");
    }
}
