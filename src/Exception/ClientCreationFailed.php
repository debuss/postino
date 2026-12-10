<?php

declare(strict_types=1);

namespace Postino\Exception;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;

/**
 * The ClientContainer could not create a client; the previous exception tells why
 * (invalid interface, loading failure, error decoder not resolvable...).
 */
final class ClientCreationFailed extends RuntimeException implements ContainerExceptionInterface, PostinoException {}
