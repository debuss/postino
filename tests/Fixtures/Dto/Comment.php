<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

use JsonSerializable;

/**
 * Serialized through jsonSerialize().
 */
final readonly class Comment implements JsonSerializable
{
    public function __construct(
        private string $text,
    ) {}

    /**
     * @return array{content: string}
     */
    public function jsonSerialize(): array
    {
        return ['content' => $this->text];
    }
}
