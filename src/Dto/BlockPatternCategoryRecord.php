<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** A category registered for insertion of block patterns. */
final class BlockPatternCategoryRecord extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly ?string $name,
        public readonly ?string $label,
        public readonly ?string $description,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        return new self(
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'label'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::additional($data, ['name', 'label', 'description']),
        );
    }
}
