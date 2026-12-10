<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

enum Priority: int
{
    case Low = 1;
    case High = 9;
}
