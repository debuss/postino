<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Maps an interface method to an HTTP POST request.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Post extends HttpMethod
{
    public function verb(): string
    {
        return 'POST';
    }
}
