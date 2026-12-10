<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Replaces the "{name}" placeholder of the path with the raw-URL-encoded value.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Path extends Param {}
