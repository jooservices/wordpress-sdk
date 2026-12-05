<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** A registered WordPress widget type, with extension fields preserved. */
final class WidgetTypeRecord extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $id,
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly ?bool $isMulti,
        public readonly ?string $classname,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]+$/D', $id) !== 1) {
            throw DefinitionFields::invalid();
        }
        return new self(
            $id,
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::flag($data, 'is_multi'),
            DefinitionFields::text($data, 'classname'),
            DefinitionFields::additional($data, ['id', 'name', 'description', 'is_multi', 'classname']),
        );
    }
}
