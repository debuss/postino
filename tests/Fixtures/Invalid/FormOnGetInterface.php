<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Invalid;

use Postino\Attribute\Field;
use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\Get;

interface FormOnGetInterface
{
    #[Get('/login')]
    #[FormUrlEncoded]
    public function login(#[Field] string $username): void;
}
