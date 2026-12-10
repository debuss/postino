<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Header;
use Postino\Attribute\Query;

interface TwoParamAttributesInterface
{
    #[Get('/users')]
    public function users(#[Query] #[Header] string $filter): string;
}
