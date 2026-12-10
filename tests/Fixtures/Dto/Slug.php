<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

use Stringable;

final readonly class Slug implements Stringable
{
    public function __construct(
        private string $value,
    ) {}

    public function __toString(): string
    {
        return $this->value;
    }
}
