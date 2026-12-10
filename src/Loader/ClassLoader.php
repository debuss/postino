<?php

declare(strict_types=1);

namespace Postino\Loader;

use Closure;

/**
 * Makes a generated client class available to the current process.
 */
interface ClassLoader
{
    /**
     * Called only when $class does not exist yet. After this call, $class must exist.
     *
     * The source is produced lazily so that caching loaders can skip generation entirely.
     *
     * @param string                $class     fully-qualified name of the generated class
     * @param class-string          $interface the client interface it implements
     * @param Closure(): string     $source    returns the class source, starting with
     *                                         `declare(strict_types=1);` and without `<?php`
     */
    public function load(string $class, string $interface, Closure $source): void;
}
