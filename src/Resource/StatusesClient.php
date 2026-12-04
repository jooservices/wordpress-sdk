<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\DefinitionCollection;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\StatusDefinition;
use JOOservices\WordPressSdk\SiteClient;

/** Read-only WordPress post-status definitions. */
final readonly class StatusesClient
{
    private const ROUTE = 'wp/v2/statuses';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return DefinitionCollection<StatusDefinition>
     */
    public function list(array $filters = []): DefinitionCollection
    {
        return DefinitionCollection::fromResponse(
            $this->site->read(self::ROUTE, $filters),
            static fn(array $data, string $slug): StatusDefinition => StatusDefinition::fromWordPress($data, $slug),
        );
    }

    public function get(string $slug, string $context = 'view'): StatusDefinition
    {
        $slug = DefinitionFields::routeSlug($slug);
        return StatusDefinition::fromWordPress(
            DefinitionFields::record($this->site->read(self::ROUTE . '/' . $slug, ['context' => $context])),
            $slug,
        );
    }
}
