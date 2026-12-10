<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Compile;

/**
 * No Postino attribute: not a client, nothing is generated.
 */
interface NotAClientInterface
{
    public function run(): void;
}
