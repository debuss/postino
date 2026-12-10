<?php

declare(strict_types=1);

namespace Postino\Tests\Support;

use Closure;
use Postino\Loader\ClassLoader;
use Postino\Loader\EvalLoader;

/**
 * Records which classes were loaded, then delegates to another loader.
 */
final class SpyLoader implements ClassLoader
{
    /** @var list<string> */
    public array $loaded = [];

    public function __construct(
        private readonly ?ClassLoader $inner = new EvalLoader(),
    ) {}

    public function load(string $class, string $interface, Closure $source): void
    {
        $this->loaded[] = $class;
        $this->inner?->load($class, $interface, $source);
    }
}
