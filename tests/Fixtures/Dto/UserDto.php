<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

final readonly class UserDto
{
    public function __construct(
        public string $login,
        public int $id,
    ) {}
}
