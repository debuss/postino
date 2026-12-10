<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Body;
use Postino\Attribute\Get;

interface BodyOnGetInterface
{
    #[Get('/users')]
    public function search(#[Body] string $criteria): string;
}
