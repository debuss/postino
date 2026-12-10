<?php

declare(strict_types=1);

namespace Postino\Metadata;

use Postino\Attribute\Param;

/**
 * @internal
 */
final readonly class ParamMetadata
{
    /**
     * @param class-string<Param> $kind     Path::class, Query::class, Header::class or Body::class
     * @param string              $name     placeholder, query key or header name
     * @param int                 $position zero-based position in the method signature
     */
    public function __construct(
        public string $kind,
        public string $name,
        public int $position,
        public bool $nullable,
    ) {}
}
