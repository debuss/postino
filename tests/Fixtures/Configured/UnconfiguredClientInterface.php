<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Configured;

use Postino\Attribute\Get;

/**
 * No #[HttpClient]: needs a base URL.
 */
interface UnconfiguredClientInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
