<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\DefinitionCollection;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\TaxonomyDefinition;
use JOOservices\WordPressSdk\SiteClient;

/** Read-only WordPress taxonomy definitions. */
final readonly class TaxonomiesClient
{
    private const ROUTE = 'wp/v2/taxonomies';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return DefinitionCollection<TaxonomyDefinition>
     */
    public function list(array $filters = []): DefinitionCollection
    {
        return DefinitionCollection::fromResponse(
            $this->site->read(self::ROUTE, $filters),
            static fn(array $data, string $slug): TaxonomyDefinition => TaxonomyDefinition::fromWordPress($data, $slug),
        );
    }

    public function get(string $slug, string $context = 'view'): TaxonomyDefinition
    {
        $slug = DefinitionFields::routeSlug($slug);
        return TaxonomyDefinition::fromWordPress(
            DefinitionFields::record($this->site->read(self::ROUTE . '/' . $slug, ['context' => $context])),
            $slug,
        );
    }
}
