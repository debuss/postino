<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Maps an interface method to an HTTP HEAD request.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Head extends HttpMethod
{
    public function verb(): string
    {
        return 'HEAD';
    }
}
