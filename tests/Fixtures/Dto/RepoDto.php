<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

final readonly class RepoDto
{
    public function __construct(
        public string $name,
        public int $stars,
    ) {}
}
