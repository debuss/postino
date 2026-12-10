<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Countable;
use Postino\Attribute\Get;
use Traversable;

interface IntersectionReturnInterface
{
    /**
     * @return Countable&Traversable<mixed>
     */
    #[Get('/users')]
    public function users(): Countable&Traversable;
}
