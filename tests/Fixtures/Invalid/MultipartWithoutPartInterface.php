<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Multipart;
use Postino\Attribute\Post;

interface MultipartWithoutPartInterface
{
    #[Post('/upload')]
    #[Multipart]
    public function upload(): void;
}
