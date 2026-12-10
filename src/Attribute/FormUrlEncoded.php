<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * Sends the #[Field] parameters as an application/x-www-form-urlencoded body.
 *
 * Not allowed on GET/HEAD, nor with #[Body] or #[Multipart].
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class FormUrlEncoded {}
