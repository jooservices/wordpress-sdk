<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** HTML form/preview and encoded instance returned by WordPress. */
final class WidgetEncodeResult extends Dto
{
    /** @param array<string, mixed> $instance
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly string $form,
        public readonly string $preview,
        public readonly array $instance,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $form = $data['form'] ?? null;
        $preview = $data['preview'] ?? null;
        $instance = DefinitionFields::map($data, 'instance');
        if (! is_string($form) || ! is_string($preview) || $instance === null) {
            throw DefinitionFields::invalid();
        }
        return new self(
            $form,
            $preview,
            $instance,
            DefinitionFields::additional($data, ['form', 'preview', 'instance']),
        );
    }
}
