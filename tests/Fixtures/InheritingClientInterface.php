<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Get;

/**
 * Methods of parent interfaces are part of the client.
 */
interface InheritingClientInterface extends PingClientInterface
{
    #[Get('/pong')]
    public function pong(): string;
}
