<?php

declare(strict_types=1);

namespace Postino\Codec;

use Postino\Exception\DecodingFailed;
use Psr\Http\Message\ResponseInterface;

/**
 * Turns a successful response into the value returned by the client method.
 */
interface ResponseDecoder
{
    /**
     * @param string $type a PHP type ("int", "?App\Dto\User", "array"...) or the string given to
     *                     #[Returns] ("list<App\Dto\Repo>"...). Never "void" nor ResponseInterface:
     *                     those are handled before the decoder is called.
     *
     * @throws DecodingFailed
     */
    public function decode(ResponseInterface $response, string $type): mixed;
}
