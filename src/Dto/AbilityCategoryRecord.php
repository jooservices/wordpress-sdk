<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Metadata for one WordPress Ability category. */
final class AbilityCategoryRecord extends Dto
{
    /** @param array<array-key, mixed>|null $meta
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $slug,
        public readonly string $label,
        public readonly ?string $description,
        public readonly ?array $meta,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $slug = $data['slug'] ?? null;
        $label = $data['label'] ?? null;
        $description = $data['description'] ?? null;
        $meta = $data['meta'] ?? null;
        if (
            ! is_string($slug) || $slug === '' || ! is_string($label)
            || ($description !== null && ! is_string($description))
            || ($meta !== null && ! is_array($meta))
        ) {
            throw self::invalid();
        }
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }

        return new self($slug, $label, $description, $meta, $data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid Ability category response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
