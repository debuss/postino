<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Path;

interface MissingHttpAttributeInterface
{
    public function user(#[Path] string $user): string;
}
