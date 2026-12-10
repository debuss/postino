<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Body;
use Postino\Attribute\Delete;
use Postino\Attribute\Get;
use Postino\Attribute\Header;
use Postino\Attribute\Headers;
use Postino\Attribute\Path;
use Postino\Attribute\Post;
use Postino\Attribute\Put;
use Postino\Attribute\Query;

/**
 * One method per request building rule.
 */
#[Headers(['X-Layer' => 'interface', 'X-Interface' => 'yes'])]
interface RequestRulesClientInterface
{
    #[Get('/items/{id}')]
    public function path(#[Path] mixed $id): void;

    #[Get('/items/{item_id}/{id}')]
    public function renamedPath(#[Path('item_id')] string $itemId, #[Path] string $id): void;

    #[Get('/search')]
    public function query(#[Query] mixed $q = null, #[Query('per-page')] ?int $perPage = null): void;

    #[Get('/search?type=repo')]
    public function queryOnTopOfPathQuery(#[Query] string $q): void;

    #[Get('/tags')]
    public function variadicQuery(#[Query] string ...$tags): void;

    #[Get('/headers')]
    #[Headers(['X-Layer' => 'method', 'X-Method' => 'yes'])]
    public function headers(#[Header('X-Layer')] mixed $layer = null, #[Header('X-Trace')] mixed $trace = null): void;

    #[Post('/items')]
    public function body(#[Body] mixed $item): void;

    #[Put('/items')]
    #[Headers(['content-type' => 'application/merge-patch+json'])]
    public function bodyWithContentType(#[Body] mixed $item): void;

    #[Post('/items')]
    public function bodyWithHeaderParam(#[Body] mixed $item, #[Header('Content-Type')] string $type): void;

    #[Delete('/items')]
    public function optionalBody(#[Body] mixed $item = null): void;
}
