<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Adds each entry of an array<string, mixed> to the query string, with the #[Query] rules.
 *
 * A null map or a null entry is omitted. Entries and #[Query] parameters are applied in the
 * order of the parameters: a later one wins over an earlier one with the same name.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class QueryMap extends Param
{
    public function __construct()
    {
        parent::__construct();
    }
}
