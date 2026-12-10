<?php

declare(strict_types=1);

namespace Postino\Generator;

/**
 * Maps a client interface to the name of its generated implementation:
 * the namespace prefix + the interface FQCN, minus a trailing "Interface" suffix
 * (kept when the name without it is reserved by PHP, e.g. EchoInterface or ListInterface).
 *
 *     App\Clients\GithubClientInterface -> Postino\Generated\App\Clients\GithubClient
 */
final readonly class ClassNamer
{
    /** Names that are not keywords but cannot be class names. */
    private const RESERVED = [
        'array', 'bool', 'callable', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null',
        'object', 'parent', 'self', 'static', 'string', 'true', 'void',
    ];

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

        $stripped = substr($shortName, 0, -strlen('Interface'));
        if (str_ends_with($shortName, 'Interface') && $stripped !== '' && !self::isReserved($stripped)) {
            $interface = substr($interface, 0, -strlen('Interface'));
        }

        return $this->prefix === '' ? $interface : $this->prefix . '\\' . $interface;
    }

    private static function isReserved(string $name): bool
    {
        // A keyword (echo, list, print, function...) is not tokenized as an identifier.
        $tokens = \PhpToken::tokenize('<?php ' . $name . ';');

        return !isset($tokens[1]) || !$tokens[1]->is(T_STRING) || in_array(strtolower($name), self::RESERVED, true);
    }
}
