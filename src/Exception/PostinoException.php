<?php

declare(strict_types=1);

namespace Postino\Exception;

use Throwable;

/**
 * Implemented by every exception thrown by Postino.
 *
 * Transport errors raised by the PSR-18 client (Psr\Http\Client\ClientExceptionInterface)
 * are not wrapped and bubble up unchanged.
 */
interface PostinoException extends Throwable {}
