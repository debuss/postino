<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;

/**
 * A field of an application/x-www-form-urlencoded body, on a #[FormUrlEncoded] method.
 *
 * Values follow the #[Query] rules: null is omitted, arrays use http_build_query, backed
 * enums send their value, bools send true/false.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Field extends Param {}
