<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Static headers, on the interface (every method) or on a single method.
 *
 * Precedence: factory headers < interface #[Headers] < method #[Headers] < #[Header] parameters.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Headers
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public array $headers,
    ) {}
}
