<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

/**
 * A pure (non-backed) enum: not accepted in path/query/header values.
 */
enum Color
{
    case Red;
}
