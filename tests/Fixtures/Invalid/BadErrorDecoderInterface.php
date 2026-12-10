<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\HttpClient;

// @phpstan-ignore argument.type (deliberately wrong input)
#[HttpClient(errorDecoder: \stdClass::class)]
interface BadErrorDecoderInterface
{
    #[Get('/ping')]
    public function ping(): string;
}
