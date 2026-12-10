<?php

declare(strict_types=1);

namespace Postino\Exception;

use InvalidArgumentException;

/**
 * A value passed to a client method cannot be turned into a request
 * (e.g. an array given to a #[Path] parameter, a body that cannot be encoded).
 */
final class InvalidArgument extends InvalidArgumentException implements PostinoException {}
