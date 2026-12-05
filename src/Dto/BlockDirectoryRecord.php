<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** WordPress.org block metadata returned through the site's Core REST controller. */
final class BlockDirectoryRecord extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly ?string $name,
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?string $id,
        public readonly int|float|null $rating,
        public readonly ?int $ratingCount,
        public readonly ?int $activeInstalls,
        public readonly int|float|null $authorBlockRating,
        public readonly ?int $authorBlockCount,
        public readonly ?string $author,
        public readonly ?string $icon,
        public readonly ?string $lastUpdated,
        public readonly ?string $humanizedUpdated,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        return new self(
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'title'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::text($data, 'id'),
            BlockDiscoveryFields::number($data, 'rating'),
            BlockDiscoveryFields::integer($data, 'rating_count'),
            BlockDiscoveryFields::integer($data, 'active_installs'),
            BlockDiscoveryFields::number($data, 'author_block_rating'),
            BlockDiscoveryFields::integer($data, 'author_block_count'),
            DefinitionFields::text($data, 'author'),
            DefinitionFields::text($data, 'icon'),
            DefinitionFields::text($data, 'last_updated'),
            DefinitionFields::text($data, 'humanized_updated'),
            DefinitionFields::additional($data, [
                'name', 'title', 'description', 'id', 'rating', 'rating_count',
                'active_installs', 'author_block_rating', 'author_block_count',
                'author', 'icon', 'last_updated', 'humanized_updated',
            ]),
        );
    }
}
