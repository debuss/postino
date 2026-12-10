<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Field;
use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\Multipart;
use Postino\Attribute\Post;

interface FormAndMultipartInterface
{
    #[Post('/login')]
    #[FormUrlEncoded]
    #[Multipart]
    public function login(#[Field] string $username): void;
}
