<?php

declare(strict_types=1);

namespace Postino\Attribute;

use Attribute;
use Postino\Codec\ErrorDecoder;

/**
 * Configures a client interface, so that it can be created without arguments, e.g. by the
 * ClientContainer.
 *
 * - $baseUrl: used when ClientFactory::create() is given none;
 * - $errorDecoder: the ErrorDecoder of this client, resolved from the PSR-11 container of the
 *   ClientContainer when it has it, otherwise created without arguments.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class HttpClient
{
    /** The class of an ErrorDecoder: any string at runtime, checked when the interface is read. */
    public ?string $errorDecoder;

    /**
     * @param class-string<ErrorDecoder>|null $errorDecoder
     */
    public function __construct(
        public ?string $baseUrl = null,
        ?string $errorDecoder = null,
    ) {
        $this->errorDecoder = $errorDecoder;
    }
}
