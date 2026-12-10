<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Sends the value as a request header. Null values are omitted.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Header extends Param {}
