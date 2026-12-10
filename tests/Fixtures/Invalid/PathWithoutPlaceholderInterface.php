<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Path;

interface PathWithoutPlaceholderInterface
{
    #[Get('/users')]
    public function user(#[Path] string $user): string;
}
