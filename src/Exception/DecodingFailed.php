<?php

declare(strict_types=1);

namespace Postino\Exception;

use RuntimeException;

/**
 * The response body could not be decoded into the expected return type.
 */
final class DecodingFailed extends RuntimeException implements PostinoException {}
