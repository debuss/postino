<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Sends each entry of an array<string, mixed> as a header, with the #[Header] rules.
 *
 * A null map or a null entry is omitted. It has the precedence of the #[Header] parameters,
 * applied in the order of the parameters.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class HeaderMap extends Param
{
    public function __construct()
    {
        parent::__construct();
    }
}
