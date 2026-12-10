<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Head;
use Postino\Attribute\Multipart;
use Postino\Attribute\Part;

interface MultipartOnHeadInterface
{
    #[Head('/upload')]
    #[Multipart]
    public function upload(#[Part] string $file): void;
}
