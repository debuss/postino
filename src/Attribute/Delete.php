<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Maps an interface method to an HTTP DELETE request.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Delete extends HttpMethod
{
    public function verb(): string
    {
        return 'DELETE';
    }
}
