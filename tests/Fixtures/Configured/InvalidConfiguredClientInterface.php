<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Configured;

use Postino\Attribute\Get;
use Postino\Attribute\HttpClient;

#[HttpClient(baseUrl: 'https://configured.test')]
interface InvalidConfiguredClientInterface
{
    #[Get('relative')]
    public function relative(): string;
}
