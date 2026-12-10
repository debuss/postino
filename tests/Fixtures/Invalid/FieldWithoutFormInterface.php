<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Field;
use Postino\Attribute\Post;

interface FieldWithoutFormInterface
{
    #[Post('/login')]
    public function login(#[Field] string $username): void;
}
