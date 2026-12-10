<?php

declare(strict_types=1);

namespace Postino\Codec;

use Postino\Exception\InvalidArgument;

/**
 * Turns a #[Body] argument into a request body.
 */
interface BodyEncoder
{
    /**
     * @return array{string, string} the content type and the encoded body
     *
     * @throws InvalidArgument when the value cannot be encoded
     */
    public function encode(mixed $value): array;
}
