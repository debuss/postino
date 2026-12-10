<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Overrides the type handed to the ResponseDecoder, e.g. 'list<RepoDto>'.
 *
 * Needed when the declared return type (typically `array`) is not precise enough.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Returns
{
    public function __construct(
        public string $type,
    ) {}
}
