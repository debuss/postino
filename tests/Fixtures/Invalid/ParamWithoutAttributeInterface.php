<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;

interface ParamWithoutAttributeInterface
{
    #[Get('/users')]
    public function users(string $filter): string;
}
