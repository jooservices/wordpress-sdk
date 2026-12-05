<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** A WordPress.org pattern returned through the site's Core REST controller. */
final class DirectoryBlockPatternRecord extends Dto
{
    /** @param list<string>|null $categories
     *  @param list<string>|null $keywords
     *  @param list<string>|null $blockTypes
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly ?int $id,
        public readonly ?string $title,
        public readonly ?string $content,
        public readonly ?string $description,
        public readonly ?array $categories,
        public readonly ?array $keywords,
        public readonly ?int $viewportWidth,
        public readonly ?array $blockTypes,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        return new self(
            BlockDiscoveryFields::integer($data, 'id'),
            DefinitionFields::text($data, 'title'),
            DefinitionFields::text($data, 'content'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::strings($data, 'categories'),
            DefinitionFields::strings($data, 'keywords'),
            BlockDiscoveryFields::integer($data, 'viewport_width'),
            DefinitionFields::strings($data, 'block_types'),
            DefinitionFields::additional($data, [
                'id', 'title', 'content', 'description', 'categories', 'keywords',
                'viewport_width', 'block_types',
            ]),
        );
    }
}
