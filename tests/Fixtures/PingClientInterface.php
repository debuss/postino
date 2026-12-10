<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Get;

interface PingClientInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
