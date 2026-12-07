<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

final class IconCollectionRecord extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly string $slug,
        public readonly ?string $label,
        public readonly ?string $description,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $slug = $data['slug'] ?? null;
        $label = $data['label'] ?? null;
        $description = $data['description'] ?? null;
        if (
            ! is_string($slug) || $slug === ''
            || ($label !== null && ! is_string($label))
            || ($description !== null && ! is_string($description))
        ) {
            throw self::invalid();
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $record[$key] = $value;
        }
        return new self($slug, $label, $description, $record);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid icon collection response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
