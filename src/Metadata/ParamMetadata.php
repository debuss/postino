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
     * @param class-string<Param> $kind        the attribute class: Path::class, Query::class, Part::class...
     * @param string              $name        placeholder, query key, header, field or part name
     * @param int                 $position    zero-based position in the method signature
     * @param string|null         $filename    #[Part] filename
     * @param string|null         $contentType #[Part] content type
     */
    public function __construct(
        public string $kind,
        public string $name,
        public int $position,
        public bool $nullable,
        public ?string $filename = null,
        public ?string $contentType = null,
    ) {}
}
