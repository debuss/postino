<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Exception;

use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Postino\Exception\ClientException;
use Postino\Exception\HttpException;
use Postino\Exception\PostinoException;
use Postino\Exception\ServerException;

#[CoversClass(HttpException::class)]
final class HttpExceptionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, class-string<HttpException>}>
     */
    public static function statuses(): iterable
    {
        yield '400' => [400, ClientException::class];
        yield '404' => [404, ClientException::class];
        yield '499' => [499, ClientException::class];
        yield '500' => [500, ServerException::class];
        yield '503' => [503, ServerException::class];
    }

    /**
     * @param class-string<HttpException> $class
     */
    #[DataProvider('statuses')]
    public function testPicksTheClassFromTheStatus(int $status, string $class): void
    {
        $request = new Request('GET', 'https://api.test/x');
        $response = new Response($status);

        $exception = HttpException::fromResponse($request, $response);

        self::assertInstanceOf($class, $exception);
        self::assertInstanceOf(PostinoException::class, $exception);
        self::assertSame($request, $exception->getRequest());
        self::assertSame($response, $exception->getResponse());
        self::assertSame($status, $exception->getCode());
    }

    public function testMessageNamesMethodUrlAndStatus(): void
    {
        $exception = HttpException::fromResponse(new Request('DELETE', 'https://api.test/items/1?force=true'), new Response(404));

        self::assertSame('DELETE https://api.test/items/1?force=true failed with status 404 Not Found', $exception->getMessage());
    }

    public function testMessageWithoutReasonPhrase(): void
    {
        $exception = HttpException::fromResponse(new Request('GET', 'https://api.test'), new Response(599));

        self::assertSame('GET https://api.test failed with status 599', $exception->getMessage());
    }
}
