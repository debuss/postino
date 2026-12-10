<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

enum Sort: string
{
    case Created = 'created';
    case FullName = 'full_name';
}
