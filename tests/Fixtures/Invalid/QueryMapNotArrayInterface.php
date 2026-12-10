<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\QueryMap;

interface QueryMapNotArrayInterface
{
    #[Get('/search')]
    public function search(#[QueryMap] string $filters): void;
}
