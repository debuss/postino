<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures;

use Postino\Attribute\Body;
use Postino\Attribute\Delete;
use Postino\Attribute\Get;
use Postino\Attribute\Head;
use Postino\Attribute\Header;
use Postino\Attribute\Headers;
use Postino\Attribute\Options;
use Postino\Attribute\Patch;
use Postino\Attribute\Path;
use Postino\Attribute\Post;
use Postino\Attribute\Put;
use Postino\Attribute\Query;
use Postino\Attribute\Returns;
use Postino\Tests\Fixtures\Dto\IssueDto;
use Postino\Tests\Fixtures\Dto\NewIssue;
use Postino\Tests\Fixtures\Dto\RepoDto;
use Postino\Tests\Fixtures\Dto\Sort;
use Postino\Tests\Fixtures\Dto\UserDto;
use Psr\Http\Message\ResponseInterface;

/**
 * End-to-end fixture, shaped like the README example.
 */
#[Headers(['Accept' => 'application/vnd.github+json', 'X-Layer' => 'interface'])]
interface GithubClientInterface
{
    #[Get('/users/{user}')]
    public function user(#[Path] string $user): UserDto;

    #[Get('/users/{user}')]
    public function findUser(#[Path] string $user): ?UserDto;

    #[Get('/users/{user}')]
    public function rawUser(#[Path] string $user): ResponseInterface;

    #[Head('/users/{user}')]
    public function userExists(#[Path] string $user): ResponseInterface;

    /**
     * @return list<RepoDto>
     */
    #[Get('/users/{user}/repos')]
    #[Returns('list<' . RepoDto::class . '>')]
    public function repos(#[Path] string $user, #[Query] ?int $per_page = null, #[Query] ?Sort $sort = null): array;

    #[Post('/repos/{owner}/{repo}/issues')]
    public function createIssue(#[Path] string $owner, #[Path] string $repo, #[Body] NewIssue $issue): IssueDto;

    /**
     * @param array<string, mixed> $changes
     */
    #[Patch('/repos/{owner}/{repo}/issues/{number}')]
    public function updateIssue(
        #[Path] string $owner,
        #[Path] string $repo,
        #[Path] int $number,
        #[Body] array $changes,
    ): IssueDto;

    #[Put('/user/starred/{owner}/{repo}')]
    public function star(#[Path] string $owner, #[Path] string $repo): void;

    #[Delete('/user/starred/{owner}/{repo}')]
    public function unstar(#[Path] string $owner, #[Path] string $repo): void;

    #[Options('/')]
    public function options(): ResponseInterface;

    /**
     * @return array<string, mixed>
     */
    #[Get('/rate_limit')]
    public function rateLimit(): array;

    #[Get('/zen')]
    public function zen(): string;

    /**
     * @return array<string, mixed>
     */
    #[Get('/meta')]
    #[Headers(['X-Layer' => 'method', 'X-Method' => 'yes'])]
    public function meta(#[Header('X-Layer')] ?string $layer = null): array;

    /**
     * @return list<int>
     */
    #[Get('/octocat')]
    #[Returns('list<int>')]
    public function numbers(): array;

    #[Get('/fail')]
    public function fail(): never;
}
