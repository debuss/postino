<?php

declare(strict_types=1);

namespace Postino\Codec;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\TreeMapper;
use CuyZ\Valinor\MapperBuilder;
use JsonException;
use Postino\Exception\DecodingFailed;
use Psr\Http\Message\ResponseInterface;

/**
 * Hydrates JSON responses into DTOs, lists of DTOs, enums, scalars... with cuyz/valinor.
 *
 * Requires `composer require cuyz/valinor`. Any type Valinor understands works, including
 * the strings given to #[Returns] such as 'list<App\Dto\Repo>' or 'array<string, int>'.
 *
 * By default the mapper ignores JSON keys the DTO does not declare (APIs usually return
 * more fields than you need) and accepts permissive types such as mixed, so that a method
 * returning a plain array works with Valinor 1 and 2 alike. Pass your own TreeMapper to
 * change that.
 */
final readonly class ValinorResponseDecoder implements ResponseDecoder
{
    private TreeMapper $mapper;

    public function __construct(?TreeMapper $mapper = null)
    {
        $this->mapper = $mapper ?? (new MapperBuilder())
            ->allowSuperfluousKeys()
            ->allowPermissiveTypes()
            ->mapper();
    }

    public function decode(ResponseInterface $response, string $type): mixed
    {
        try {
            $source = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new DecodingFailed(
                sprintf('Cannot decode the response body as JSON (expected "%s"): %s.', $type, $e->getMessage()),
                0,
                $e,
            );
        }

        try {
            return $this->mapper->map($type, $source);
        } catch (MappingError $e) {
            throw new DecodingFailed(sprintf('Cannot map the response body to "%s": %s', $type, $e->getMessage()), 0, $e);
        }
    }
}
