<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Path;

interface UnknownPlaceholderInterface
{
    #[Get('/users/{user}/repos/{repo}')]
    public function repo(#[Path] string $user): string;
}
