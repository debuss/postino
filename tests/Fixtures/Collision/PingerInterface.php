<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Collision;

use Postino\Attribute\Get;

/**
 * Pinger and PingerInterface both map to the same generated class name.
 */
interface PingerInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
