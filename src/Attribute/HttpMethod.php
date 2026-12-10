<?php

declare(strict_types=1);

namespace Postino\Attribute;

/**
 * Base class of the HTTP verb attributes (#[Get], #[Post], ...).
 *
 * The path is appended to the client's base URL. It must start with "/" and may
 * contain "{name}" placeholders, each bound to a #[Path] parameter.
 */
abstract readonly class HttpMethod
{
    public function __construct(
        public string $path,
    ) {}

    abstract public function verb(): string;
}
