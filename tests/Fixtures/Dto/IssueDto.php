<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

final readonly class IssueDto
{
    public function __construct(
        public int $number,
        public string $title,
    ) {}
}
