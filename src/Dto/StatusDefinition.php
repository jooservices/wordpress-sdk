<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Post-status metadata advertised by WordPress REST. */
final class StatusDefinition extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $slug,
        public readonly ?string $name,
        public readonly ?bool $public,
        public readonly ?bool $private,
        public readonly ?bool $protected,
        public readonly ?bool $queryable,
        public readonly ?bool $showInList,
        public readonly ?bool $dateFloating,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, ?string $expectedSlug = null): self
    {
        return new self(
            DefinitionFields::slug($data, $expectedSlug),
            DefinitionFields::text($data, 'name'),
            DefinitionFields::flag($data, 'public'),
            DefinitionFields::flag($data, 'private'),
            DefinitionFields::flag($data, 'protected'),
            DefinitionFields::flag($data, 'queryable'),
            DefinitionFields::flag($data, 'show_in_list'),
            DefinitionFields::flag($data, 'date_floating'),
            DefinitionFields::additional($data, [
                'slug', 'name', 'public', 'private', 'protected', 'queryable',
                'show_in_list', 'date_floating',
            ]),
        );
    }
}
