<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;

interface UnionReturnInterface
{
    #[Get('/users')]
    public function users(): int|string;
}
