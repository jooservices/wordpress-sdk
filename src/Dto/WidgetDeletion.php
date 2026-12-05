<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Forced deletion removes a widget; non-forced deletion moves it to inactive widgets. */
final class WidgetDeletion extends Dto
{
    public function __construct(
        public readonly bool $deleted,
        public readonly WidgetRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $id): self
    {
        if (! array_key_exists('deleted', $data)) {
            return new self(false, WidgetRecord::fromWordPress($data, $id));
        }
        if (
            $data['deleted'] !== true
            || ! is_array($data['previous'] ?? null)
            || ! is_string($data['previous']['id'] ?? null)
        ) {
            throw DefinitionFields::invalid();
        }
        return new self(true, WidgetRecord::fromWordPress($data['previous'], $id));
    }
}
