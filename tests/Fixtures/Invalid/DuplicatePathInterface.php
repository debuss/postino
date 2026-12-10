<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Path;

interface DuplicatePathInterface
{
    #[Get('/users/{user}')]
    public function user(#[Path] string $user, #[Path('user')] string $login): string;
}
