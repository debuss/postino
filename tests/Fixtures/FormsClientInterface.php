<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Field;
use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\Get;
use Postino\Attribute\Header;
use Postino\Attribute\HeaderMap;
use Postino\Attribute\Multipart;
use Postino\Attribute\Part;
use Postino\Attribute\Post;
use Postino\Attribute\Put;
use Postino\Attribute\Query;
use Postino\Attribute\QueryMap;

/**
 * Forms, multipart bodies, query and header maps.
 */
interface FormsClientInterface
{
    #[Post('/login')]
    #[FormUrlEncoded]
    public function login(#[Field] mixed $username, #[Field('pass word')] mixed $password = null): void;

    #[Put('/login')]
    #[FormUrlEncoded]
    public function loginWithContentType(#[Field] string $username, #[Header('Content-Type')] string $type): void;

    #[Post('/upload')]
    #[Multipart]
    public function upload(
        #[Part] mixed $file,
        #[Part] mixed $title = null,
        #[Header('Content-Type')] ?string $type = null,
    ): void;

    #[Post('/upload')]
    #[Multipart]
    public function uploadNamed(
        #[Part('document', filename: 'report.csv', contentType: 'text/csv')] mixed $file,
        #[Part('note', contentType: 'text/plain; charset=utf-8')] mixed $note = null,
    ): void;

    /**
     * @param array<string, mixed>|null $filters
     */
    #[Get('/search')]
    public function search(#[Query] ?string $q = null, #[QueryMap] mixed $filters = null, #[Query] ?string $sort = null): void;

    /**
     * @param iterable<string, mixed> $headers
     */
    #[Get('/headers')]
    public function headers(#[HeaderMap] ?iterable $headers, #[Header('X-Last')] ?string $last = null): void;

    /**
     * @param mixed $headers no native type: checked at call time
     */
    #[Get('/headers')]
    public function untypedHeaders(#[HeaderMap] $headers): void;
}
