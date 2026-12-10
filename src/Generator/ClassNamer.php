<?php

declare(strict_types=1);

namespace Postino\Generator;

/**
 * Maps a client interface to the name of its generated implementation:
 * the namespace prefix + the interface FQCN, minus a trailing "Interface" suffix.
 *
 *     App\Clients\GithubClientInterface -> Postino\Generated\App\Clients\GithubClient
 */
final readonly class ClassNamer
{
    private string $prefix;

    public function __construct(string $namespace = 'Postino\\Generated')
    {
        $this->prefix = trim($namespace, '\\');
    }

    public function generatedName(string $interface): string
    {
        $interface = ltrim($interface, '\\');
        $separator = strrpos($interface, '\\');
        $shortName = $separator === false ? $interface : substr($interface, $separator + 1);

        if (strlen($shortName) > strlen('Interface') && str_ends_with($shortName, 'Interface')) {
            $interface = substr($interface, 0, -strlen('Interface'));
        }

        return $this->prefix === '' ? $interface : $this->prefix . '\\' . $interface;
    }
}
