<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Taxonomy metadata advertised by WordPress REST. */
final class TaxonomyDefinition extends Dto
{
    /** @param list<string>|null $types
     *  @param array<string, mixed>|null $labels
     *  @param array<string, mixed>|null $capabilities
     *  @param array<string, mixed>|null $visibility
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly string $slug,
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly ?bool $hierarchical,
        public readonly ?string $restNamespace,
        public readonly ?string $restBase,
        public readonly ?array $types,
        public readonly ?array $labels,
        public readonly ?array $capabilities,
        public readonly ?array $visibility,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, ?string $expectedSlug = null): self
    {
        return new self(
            DefinitionFields::slug($data, $expectedSlug),
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::flag($data, 'hierarchical'),
            DefinitionFields::text($data, 'rest_namespace'),
            DefinitionFields::text($data, 'rest_base'),
            DefinitionFields::strings($data, 'types'),
            DefinitionFields::map($data, 'labels'),
            DefinitionFields::map($data, 'capabilities'),
            DefinitionFields::map($data, 'visibility'),
            DefinitionFields::additional($data, [
                'slug', 'name', 'description', 'hierarchical', 'rest_namespace',
                'rest_base', 'types', 'labels', 'capabilities', 'visibility',
            ]),
        );
    }
}
