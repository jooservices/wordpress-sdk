<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Block Editor metadata for a URL, with complete WordPress REST data. */
final class UrlDetailsRecord extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly string $title,
        public readonly string $icon,
        public readonly string $description,
        public readonly string $image,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if ($data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }
        foreach (['title', 'icon', 'description', 'image'] as $field) {
            if (! is_string($data[$field] ?? null)) {
                throw self::invalid();
            }
        }
        return new self($data['title'], $data['icon'], $data['description'], $data['image'], $data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid URL details response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
