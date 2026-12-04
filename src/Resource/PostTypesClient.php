<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\DefinitionCollection;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\PostTypeDefinition;
use JOOservices\WordPressSdk\SiteClient;

/** Read-only WordPress post-type definitions. */
final readonly class PostTypesClient
{
    private const ROUTE = 'wp/v2/types';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return DefinitionCollection<PostTypeDefinition>
     */
    public function list(array $filters = []): DefinitionCollection
    {
        return DefinitionCollection::fromResponse(
            $this->site->read(self::ROUTE, $filters),
            static fn(array $data, string $slug): PostTypeDefinition => PostTypeDefinition::fromWordPress($data, $slug),
        );
    }

    public function get(string $slug, string $context = 'view'): PostTypeDefinition
    {
        $slug = DefinitionFields::routeSlug($slug);
        return PostTypeDefinition::fromWordPress(
            DefinitionFields::record($this->site->read(self::ROUTE . '/' . $slug, ['context' => $context])),
            $slug,
        );
    }
}
