<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * A part of a multipart/form-data body, on a #[Multipart] method.
 *
 * - a StreamInterface or an SplFileInfo is sent as a file: its filename is $filename, or the
 *   base name of the file, and its content type $contentType, or application/octet-stream;
 * - a scalar, a Stringable or a backed enum is sent as text (as a file when $filename is set);
 * - a list sends one part per item, with the same name; null is omitted.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Part extends Param
{
    public function __construct(
        ?string $name = null,
        public ?string $filename = null,
        public ?string $contentType = null,
    ) {
        parent::__construct($name);
    }
}
