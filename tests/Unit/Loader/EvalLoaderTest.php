<?php

declare(strict_types=1);

namespace Postino\Tests\Unit\Loader;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Postino\Loader\EvalLoader;
use Postino\Tests\Fixtures\PingClientInterface;

#[CoversClass(EvalLoader::class)]
final class EvalLoaderTest extends TestCase
{
    public function testEvaluatesTheSource(): void
    {
        $class = 'Postino\Tests\Generated\EvalLoaderTest\Evaluated';

        (new EvalLoader())->load(
            $class,
            PingClientInterface::class,
            static fn(): string => "declare(strict_types=1);\n\nnamespace Postino\Tests\Generated\EvalLoaderTest;\n\nfinal class Evaluated {}\n",
        );

        self::assertTrue(class_exists($class, false));
    }
}
