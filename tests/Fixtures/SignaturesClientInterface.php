<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Body;
use Postino\Attribute\Get;
use Postino\Attribute\Header;
use Postino\Attribute\Post;
use Postino\Attribute\Query;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\Dto\UserDto;

/**
 * Exercises signature copying in the generator.
 */
interface SignaturesClientInterface
{
    public const DEFAULT_LIMIT = 30;

    /**
     * Search things.
     */
    #[Get('/search')]
    public function search(
        #[Query] string $q,
        #[Query] int $limit = self::DEFAULT_LIMIT,
        #[Query] Sort $sort = Sort::Created,
        #[Query] int|string|null $page = null,
    ): ?UserDto;

    /**
     * @return list<string>
     */
    #[Get('/tags')]
    public function tags(#[Header('X-Id')] string $id, #[Query] string ...$tags): array;

    /**
     * @param array<string, mixed> $payload
     */
    #[Post('/ref')]
    public function byRef(#[Body] array &$payload): mixed;

    #[Get('/nothing')]
    public function nothing(): void;

    #[Get('/never')]
    public function never(): never;

    /**
     * @return mixed
     */
    #[Get('/untyped')]
    public function untyped();
}
