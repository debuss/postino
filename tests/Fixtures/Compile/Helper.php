<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Compile;

/**
 * A class mentioning interface_exists() and the word interface: not an interface declaration.
 */
final class Helper
{
    public function isInterface(string $name): bool
    {
        return interface_exists($name);
    }
}
