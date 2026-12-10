<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Returns;

interface EmptyReturnsInterface
{
    /**
     * @return array<mixed>
     */
    #[Get('/users')]
    #[Returns('')]
    public function users(): array;
}
