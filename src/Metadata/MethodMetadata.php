<?php

declare(strict_types=1);

namespace Postino\Metadata;

/**
 * @internal
 */
final readonly class MethodMetadata
{
    /**
     * @param array<int, ParamMetadata> $params     keyed by position
     * @param array<string, string>     $headers    method-level #[Headers]
     * @param string                    $returnType type handed to the decoder: the #[Returns] type if any,
     *                                              otherwise the declared return type ("?Foo" when nullable),
     *                                              "void" for void/never, "mixed" when undeclared
     * @param bool                      $nullable   whether the declared return type accepts null
     */
    public function __construct(
        public string $name,
        public string $verb,
        public string $path,
        public array $params,
        public array $headers,
        public string $returnType,
        public bool $nullable,
    ) {}
}
