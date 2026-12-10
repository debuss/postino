<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\HttpClient;

#[HttpClient(baseUrl: ' ')]
interface EmptyBaseUrlInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
