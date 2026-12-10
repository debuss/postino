<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Adds the value to the query string. Null values are omitted.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Query extends Param {}
