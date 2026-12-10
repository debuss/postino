<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\Post;
use Postino\Attribute\Query;

interface FormWithoutFieldInterface
{
    #[Post('/login')]
    #[FormUrlEncoded]
    public function login(#[Query] string $username): void;
}
