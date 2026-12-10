<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Compile\Nested;

use Postino\Attribute\Post;

interface GammaClientInterface
{
    #[Post('/items')]
    public function create(): void;
}
