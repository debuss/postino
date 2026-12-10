<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Encodes the value as the request body with the configured BodyEncoder.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Body extends Param {}
