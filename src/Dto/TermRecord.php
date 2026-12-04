<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A term record; sparse REST projections leave omitted fields null. */
final class TermRecord extends Dto
{
    /** @param array<array-key, mixed>|null $meta
     *  @param array<array-key, mixed> $additional
     */
    private function __construct(
        public readonly int $id,
        public readonly ?string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly ?string $taxonomy,
        public readonly ?string $link,
        public readonly ?int $parent,
        public readonly ?int $count,
        public readonly ?array $meta,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_int($id) || $id < 1) {
            throw self::invalid();
        }
        $meta = $data['meta'] ?? null;
        if ($meta !== null && ! is_array($meta)) {
            throw self::invalid();
        }
        return new self(
            $id,
            self::string($data, 'name'),
            self::string($data, 'slug'),
            self::string($data, 'description'),
            self::string($data, 'taxonomy'),
            self::string($data, 'link'),
            self::integer($data, 'parent'),
            self::integer($data, 'count'),
            $meta,
            array_diff_key($data, array_flip([
                'id', 'name', 'slug', 'description', 'taxonomy', 'link', 'parent', 'count', 'meta',
            ])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function string(array $data, string $field): ?string
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_string($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    /** @param array<array-key, mixed> $data */
    private static function integer(array $data, string $field): ?int
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_int($data[$field]) || $data[$field] < 0) {
            throw self::invalid();
        }
        return $data[$field];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid term data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
