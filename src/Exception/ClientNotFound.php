<?php

declare(strict_types=1);

namespace Postino\Exception;

use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

/**
 * The ClientContainer has no client for this identifier: not an interface, or neither
 * #[HttpClient] nor a base URL given to the container.
 */
final class ClientNotFound extends RuntimeException implements NotFoundExceptionInterface, PostinoException {}
