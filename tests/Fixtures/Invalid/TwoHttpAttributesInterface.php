<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Get;
use Postino\Attribute\Post;

interface TwoHttpAttributesInterface
{
    #[Get('/users')]
    #[Post('/users')]
    public function users(): string;
}
