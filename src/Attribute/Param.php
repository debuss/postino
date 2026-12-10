<?php

declare(strict_types=1);

namespace Postino\Attribute;

/**
 * Base class of the parameter attributes (#[Path], #[Query], #[Header], #[Body]).
 *
 * When $name is null, the PHP parameter name is used.
 */
abstract readonly class Param
{
    public function __construct(
        public ?string $name = null,
    ) {}
}
