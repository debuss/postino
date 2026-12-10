<?php

declare(strict_types=1);

namespace Postino\Loader;

use Closure;
use Postino\Exception\LoadingFailed;
use ReflectionClass;

/**
 * Writes each generated class to its own PHP file and includes it, so opcache can cache it.
 *
 * A cached file is regenerated when the interface file is newer than it. Files are
 * written atomically (temporary file + rename), so concurrent workers never include a
 * half-written class.
 */
final readonly class FileCacheLoader implements ClassLoader
{
    private string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/\\');
    }

    /**
     * @param class-string      $interface
     * @param Closure(): string $source
     */
    public function load(string $class, string $interface, Closure $source): void
    {
        $file = $this->fileFor($class);

        if (!$this->isFresh($file, $interface)) {
            $this->write($file, "<?php\n\n" . $source());
        }

        require $file;
    }

    /**
     * Path of the cache file holding $class.
     */
    public function fileFor(string $class): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . str_replace('\\', '_', ltrim($class, '\\')) . '.php';
    }

    /**
     * @param class-string $interface
     */
    private function isFresh(string $file, string $interface): bool
    {
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return false;
        }

        $interfaceFile = (new ReflectionClass($interface))->getFileName();
        if ($interfaceFile === false) {
            return false;
        }

        $interfaceTime = @filemtime($interfaceFile);
        $cacheTime = @filemtime($file);

        return $interfaceTime !== false && $cacheTime !== false && $interfaceTime <= $cacheTime;
    }

    private function write(string $file, string $code): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new LoadingFailed(sprintf('Cannot create the cache directory "%s".', $this->directory));
        }

        // Same directory as the target, so rename() stays on one filesystem and is atomic.
        $tmp = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, $code) === false) {
            throw new LoadingFailed(sprintf('Cannot write the temporary file "%s".', $tmp));
        }

        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new LoadingFailed(sprintf('Cannot move the generated class to "%s".', $file));
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
    }
}
