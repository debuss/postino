<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;

interface UnionWithNullReturnInterface
{
    #[Get('/users')]
    public function users(): int|string|null;
}
