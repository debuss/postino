<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Body;
use Postino\Attribute\Post;

interface TwoBodiesInterface
{
    #[Post('/users')]
    public function create(#[Body] string $first, #[Body] string $second): string;
}
