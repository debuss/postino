<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Sends the #[Part] parameters as a multipart/form-data body.
 *
 * Not allowed on GET/HEAD, nor with #[Body] or #[FormUrlEncoded]. The Content-Type header,
 * which carries the boundary, is always set by Postino.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Multipart {}
