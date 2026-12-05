<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Registered pattern metadata; content retains its WordPress block markup. */
final class RegisteredBlockPatternRecord extends Dto
{
    /** @param list<string>|null $blockTypes
     *  @param list<string>|null $categories
     *  @param list<string>|null $keywords
     *  @param list<string>|null $postTypes
     *  @param list<string>|null $templateTypes
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly ?string $name,
        public readonly ?string $title,
        public readonly ?string $content,
        public readonly ?string $description,
        public readonly int|float|null $viewportWidth,
        public readonly ?bool $inserter,
        public readonly ?array $categories,
        public readonly ?array $keywords,
        public readonly ?array $blockTypes,
        public readonly ?array $postTypes,
        public readonly ?array $templateTypes,
        public readonly ?string $source,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        return new self(
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'title'),
            DefinitionFields::text($data, 'content'),
            DefinitionFields::text($data, 'description'),
            BlockDiscoveryFields::number($data, 'viewport_width'),
            DefinitionFields::flag($data, 'inserter'),
            DefinitionFields::strings($data, 'categories'),
            DefinitionFields::strings($data, 'keywords'),
            DefinitionFields::strings($data, 'block_types'),
            DefinitionFields::strings($data, 'post_types'),
            DefinitionFields::strings($data, 'template_types'),
            DefinitionFields::text($data, 'source'),
            DefinitionFields::additional($data, [
                'name', 'title', 'content', 'description', 'viewport_width', 'inserter',
                'categories', 'keywords', 'block_types', 'post_types', 'template_types', 'source',
            ]),
        );
    }
}
