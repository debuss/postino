<?php

declare(strict_types=1);

namespace Postino\Codec;

use JsonException;
use Postino\Exception\DecodingFailed;
use Psr\Http\Message\ResponseInterface;

/**
 * Default decoder: json_decode() into scalars and arrays, checked against the type.
 *
 * Supports mixed, null, bool, int, float, string, array, iterable, list, their nullable
 * forms (?T, T|null) and generic arrays such as list<int> or array<string, mixed>
 * (the container is checked, not each element). Class types need a hydrating decoder
 * such as ValinorResponseDecoder: this decoder fails with an explicit message.
 */
final readonly class JsonResponseDecoder implements ResponseDecoder
{
    /** Types accepted as the whole return type. */
    private const TOP_LEVEL_TYPES = ['mixed', 'null', 'bool', 'true', 'false', 'int', 'float', 'string', 'array', 'list', 'iterable'];

    /** Built-in and pseudo types accepted inside generic arrays (only the container is checked). */
    private const INNER_TYPES = [
        'mixed', 'null', 'bool', 'true', 'false', 'int', 'float', 'string', 'array', 'list', 'iterable',
        'scalar', 'array-key', 'positive-int', 'negative-int', 'non-negative-int', 'non-positive-int',
        'non-empty-string', 'numeric-string', 'non-empty-array', 'non-empty-list',
    ];

    private const GENERIC_ARRAY = '/^(array|list|non-empty-array|non-empty-list|iterable)\s*<(.+)>$/is';

    public function decode(ResponseInterface $response, string $type): mixed
    {
        [$base, $nullable] = self::splitNullable($type);
        $this->assertSupported($base, $type);

        try {
            $value = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new DecodingFailed(
                sprintf('Cannot decode the response body as JSON (expected "%s"): %s.', $type, $e->getMessage()),
                0,
                $e,
            );
        }

        $lower = strtolower($base);

        if ($value === null && ($nullable || $lower === 'mixed' || $lower === 'null')) {
            return null;
        }

        $valid = match ($lower) {
            'mixed' => true,
            'null' => false,
            'bool' => is_bool($value),
            'true' => $value === true,
            'false' => $value === false,
            'int' => is_int($value),
            'float' => is_float($value) || is_int($value),
            'string' => is_string($value),
            'array', 'iterable' => is_array($value),
            'list' => is_array($value) && array_is_list($value),
            default => $this->isValidGenericArray($value, $base),
        };

        if (!$valid) {
            throw new DecodingFailed(sprintf('The response body does not match the type "%s": got %s.', $type, get_debug_type($value)));
        }

        return $lower === 'float' && is_int($value) ? (float) $value : $value;
    }

    /**
     * Splits "?T" and "T|null" / "null|T" into [T, true].
     *
     * @return array{string, bool}
     */
    private static function splitNullable(string $type): array
    {
        $type = trim($type);

        if (str_starts_with($type, '?')) {
            return [trim(substr($type, 1)), true];
        }

        if (str_contains($type, '|') && !str_contains($type, '<') && !str_contains($type, '{')) {
            $parts = array_map(trim(...), explode('|', $type));
            $others = array_values(array_filter($parts, static fn(string $part): bool => strtolower($part) !== 'null'));

            if (count($parts) === 2 && count($others) === 1) {
                return [$others[0], true];
            }
        }

        return [$type, false];
    }

    private function assertSupported(string $base, string $type): void
    {
        $identifiers = [$base];
        $allowed = self::TOP_LEVEL_TYPES;
        if (preg_match(self::GENERIC_ARRAY, $base, $matches) === 1) {
            preg_match_all('/[A-Za-z_\\\\][A-Za-z0-9_\\\\-]*/', $matches[2], $found);
            $identifiers = $found[0];
            $allowed = self::INNER_TYPES;
        }

        foreach ($identifiers as $identifier) {
            if (in_array(strtolower($identifier), $allowed, true)) {
                continue;
            }

            if (class_exists($identifier) || interface_exists($identifier) || enum_exists($identifier)) {
                throw new DecodingFailed(sprintf(
                    'Cannot decode the response into "%s": %s only produces scalars and arrays. '
                    . 'Configure a hydrating decoder, e.g. new ClientFactory(..., decoder: new ValinorResponseDecoder()).',
                    $type,
                    self::class,
                ));
            }

            throw new DecodingFailed(sprintf(
                'Cannot decode the response into "%s": unsupported type for %s. '
                . 'Configure a decoder that understands it, e.g. ValinorResponseDecoder.',
                $type,
                self::class,
            ));
        }
    }

    private function isValidGenericArray(mixed $value, string $base): bool
    {
        if (!is_array($value) || preg_match(self::GENERIC_ARRAY, $base, $matches) !== 1) {
            return false;
        }

        $container = strtolower($matches[1]);

        if (str_starts_with($container, 'non-empty') && $value === []) {
            return false;
        }

        return !str_ends_with($container, 'list') || array_is_list($value);
    }
}
