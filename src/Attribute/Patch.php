<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Maps an interface method to an HTTP PATCH request.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Patch extends HttpMethod
{
    public function verb(): string
    {
        return 'PATCH';
    }
}
