<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A WordPress Font Library collection, with its complete provider data. */
final class FontCollectionRecord extends Dto
{
    /** @param list<array<array-key, mixed>>|null $categories
     *  @param list<array<array-key, mixed>>|null $fontFamilies
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $slug,
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly ?array $categories,
        public readonly ?array $fontFamilies,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $slug = $data['slug'] ?? null;
        $name = $data['name'] ?? null;
        $description = $data['description'] ?? null;
        if (
            ! is_string($slug) || $slug === ''
            || ($name !== null && ! is_string($name))
            || ($description !== null && ! is_string($description))
        ) {
            throw self::invalid();
        }
        $categories = self::checkedCollection($data['categories'] ?? null);
        $fontFamilies = self::checkedCollection($data['font_families'] ?? null);
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }
        return new self($slug, $name, $description, $categories, $fontFamilies, $data);
    }

    /** @return list<array<array-key, mixed>>|null */
    private static function checkedCollection(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalid();
        }
        $items = [];
        foreach ($value as $item) {
            if (! is_array($item) || array_is_list($item)) {
                throw self::invalid();
            }
            $items[] = $item;
        }
        return $items;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress font collection response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
