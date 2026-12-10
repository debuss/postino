<?php

declare(strict_types=1);

namespace Postino\Exception;

use RuntimeException;

/**
 * A generated class could not be written to or loaded from the cache directory.
 */
final class LoadingFailed extends RuntimeException implements PostinoException {}
