<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Dto;

/**
 * Serialized through its public properties.
 */
final class NewIssue
{
    private string $secret = 'not serialized';

    /**
     * @param list<string> $labels
     */
    public function __construct(
        public string $title,
        public string $body = '',
        public array $labels = [],
    ) {}

    public function secret(): string
    {
        return $this->secret;
    }
}
