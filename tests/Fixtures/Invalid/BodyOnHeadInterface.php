<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Body;
use Postino\Attribute\Head;

interface BodyOnHeadInterface
{
    #[Head('/users')]
    public function exists(#[Body] string $criteria): string;
}
