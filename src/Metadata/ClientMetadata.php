<?php

declare(strict_types=1);

namespace Postino\Metadata;

use Postino\Codec\ErrorDecoder;
use Postino\Exception\InvalidClientDefinition;

/**
 * @internal
 */
final readonly class ClientMetadata
{
    /**
     * @param class-string                  $interface
     * @param array<string, string>         $headers   interface-level #[Headers]
     * @param array<string, MethodMetadata> $methods   keyed by method name
     * @param string|null                   $baseUrl   #[HttpClient] base URL
     * @param class-string<ErrorDecoder>|null $errorDecoder #[HttpClient] error decoder
     */
    public function __construct(
        public string $interface,
        public array $headers,
        public array $methods,
        public ?string $baseUrl = null,
        public ?string $errorDecoder = null,
    ) {}

    public function method(string $name): MethodMetadata
    {
        return $this->methods[$name]
            ?? throw new InvalidClientDefinition(sprintf('%s::%s() is not a client method.', $this->interface, $name));
    }
}
