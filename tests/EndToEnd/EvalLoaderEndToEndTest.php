<?php

declare(strict_types=1);

namespace Postino\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\CoversNothing;
use Postino\Loader\ClassLoader;
use Postino\Loader\EvalLoader;

#[CoversNothing]
final class EvalLoaderEndToEndTest extends EndToEndTestCase
{
    protected function loader(): ClassLoader
    {
        return new EvalLoader();
    }

    protected function generatedNamespace(): string
    {
        return 'Postino\Tests\Generated\Eval';
    }
}
