<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Codec;

use CuyZ\Valinor\MapperBuilder;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Codec\ValinorResponseDecoder;
use Postino\Exception\DecodingFailed;
use Postino\Tests\Fixtures\Dto\RepoDto;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\Dto\UserDto;

#[CoversClass(ValinorResponseDecoder::class)]
final class ValinorResponseDecoderTest extends TestCase
{
    public function testHydratesADto(): void
    {
        $user = (new ValinorResponseDecoder())->decode(new Response(200, [], '{"login":"debuss","id":7}'), UserDto::class);

        self::assertEquals(new UserDto('debuss', 7), $user);
    }

    public function testIgnoresSuperfluousKeysByDefault(): void
    {
        $user = (new ValinorResponseDecoder())->decode(
            new Response(200, [], '{"login":"debuss","id":7,"site_admin":false}'),
            UserDto::class,
        );

        self::assertEquals(new UserDto('debuss', 7), $user);
    }

    public function testHydratesGenericTypes(): void
    {
        $repos = (new ValinorResponseDecoder())->decode(
            new Response(200, [], '[{"name":"postino","stars":3},{"name":"piccolo","stars":5}]'),
            'list<' . RepoDto::class . '>',
        );

        self::assertEquals([new RepoDto('postino', 3), new RepoDto('piccolo', 5)], $repos);
    }

    public function testHydratesNullableTypesScalarsAndEnums(): void
    {
        $decoder = new ValinorResponseDecoder();

        self::assertNull($decoder->decode(new Response(200, [], 'null'), '?' . UserDto::class));
        self::assertSame(42, $decoder->decode(new Response(200, [], '42'), 'int'));
        self::assertSame(Sort::Created, $decoder->decode(new Response(200, [], '"created"'), Sort::class));
    }

    public function testAcceptsACustomMapper(): void
    {
        $decoder = new ValinorResponseDecoder((new MapperBuilder())->mapper());

        $this->expectException(DecodingFailed::class);

        // Without allowSuperfluousKeys(), the extra key is an error.
        $decoder->decode(new Response(200, [], '{"login":"debuss","id":7,"extra":true}'), UserDto::class);
    }

    public function testWrapsMappingErrors(): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage(sprintf('Cannot map the response body to "%s"', UserDto::class));

        (new ValinorResponseDecoder())->decode(new Response(200, [], '{"login":"debuss"}'), UserDto::class);
    }

    public function testWrapsInvalidJson(): void
    {
        $this->expectException(DecodingFailed::class);
        $this->expectExceptionMessage('Cannot decode the response body as JSON');

        (new ValinorResponseDecoder())->decode(new Response(200, [], '<html>'), UserDto::class);
    }
}
