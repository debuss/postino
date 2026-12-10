<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;

interface StaticMethodInterface
{
    #[Get('/users')]
    public static function users(): string;
}
