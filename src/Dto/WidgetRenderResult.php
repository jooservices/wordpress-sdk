<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** HTML widget preview returned by WordPress, without altering its markup. */
final class WidgetRenderResult extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(public readonly string $preview, public readonly array $additional)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $preview = $data['preview'] ?? null;
        if (! is_string($preview)) {
            throw DefinitionFields::invalid();
        }
        return new self($preview, DefinitionFields::additional($data, ['preview']));
    }
}
