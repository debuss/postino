<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Compile;

use Postino\Attribute\Get;
use Postino\Attribute\HttpClient;

#[HttpClient(baseUrl: 'https://alpha.test')]
interface AlphaClientInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
