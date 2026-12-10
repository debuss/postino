<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Part;
use Postino\Attribute\Post;

interface PartWithoutMultipartInterface
{
    #[Post('/upload')]
    public function upload(#[Part] string $file): void;
}
