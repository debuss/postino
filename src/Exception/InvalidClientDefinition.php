<?php

declare(strict_types=1);

namespace Postino\Exception;

use LogicException;

/**
 * The client interface is not a valid Postino definition (missing attribute, unknown
 * placeholder, unsupported return type...). Thrown when the client is created.
 */
final class InvalidClientDefinition extends LogicException implements PostinoException {}
