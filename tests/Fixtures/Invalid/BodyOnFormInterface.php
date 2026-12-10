<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Body;
use Postino\Attribute\Field;
use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\Post;

interface BodyOnFormInterface
{
    #[Post('/login')]
    #[FormUrlEncoded]
    public function login(#[Field] string $username, #[Body] mixed $body): void;
}
