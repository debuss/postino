<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Configured;

use Postino\Attribute\Get;
use Postino\Attribute\HttpClient;
use Postino\Attribute\Path;

#[HttpClient(baseUrl: 'https://configured.test/v1', errorDecoder: NotFoundErrorDecoder::class)]
interface ConfiguredClientInterface
{
    #[Get('/items/{id}')]
    public function item(#[Path] int $id): string;
}
