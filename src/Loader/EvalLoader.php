<?php

declare(strict_types=1);

namespace Postino\Loader;

use Closure;

/**
 * Generates and eval()s the class on every process start.
 *
 * Zero configuration: ideal for development, tests and long-running workers. In
 * classic PHP-FPM production setups prefer FileCacheLoader so that opcache can keep
 * the generated classes.
 */
final readonly class EvalLoader implements ClassLoader
{
    /**
     * @param class-string      $interface
     * @param Closure(): string $source
     */
    public function load(string $class, string $interface, Closure $source): void
    {
        eval($source());
    }
}
