<?php

declare(strict_types=1);

namespace Postino\Codec;

use JsonException;
use Postino\Exception\InvalidArgument;

/**
 * Encodes the body as JSON with json_encode(): objects are serialized through their
 * public properties, or through jsonSerialize() when they implement JsonSerializable.
 */
final readonly class JsonBodyEncoder implements BodyEncoder
{
    public const DEFAULT_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(
        private int $flags = self::DEFAULT_FLAGS,
    ) {}

    public function encode(mixed $value): array
    {
        try {
            return ['application/json', json_encode($value, $this->flags | JSON_THROW_ON_ERROR)];
        } catch (JsonException $e) {
            throw new InvalidArgument(sprintf('Cannot encode the request body as JSON: %s.', $e->getMessage()), 0, $e);
        }
    }
}
