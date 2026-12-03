<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A post or page response with common typed fields and preserved extension fields. */
final class ContentRecord extends Dto
{
    /** @param array<array-key, mixed> $additional */
    private function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly ?string $status,
        public readonly ?string $slug,
        public readonly ?string $link,
        public readonly ?RawRenderedField $title,
        public readonly ?RawRenderedField $content,
        public readonly ?RawRenderedField $excerpt,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $expectedType): self
    {
        $id = $data['id'] ?? null;
        $type = $data['type'] ?? $expectedType;
        if (! is_int($id) || $id < 1 || $type !== $expectedType) {
            throw self::invalid();
        }
        return new self(
            $id,
            $expectedType,
            self::optionalString($data, 'status'),
            self::optionalString($data, 'slug'),
            self::optionalString($data, 'link'),
            self::textField($data, 'title'),
            self::textField($data, 'content'),
            self::textField($data, 'excerpt'),
            array_diff_key($data, array_flip(['id', 'type', 'status', 'slug', 'link', 'title', 'content', 'excerpt'])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function optionalString(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_string($data[$key])) {
            throw self::invalid();
        }

        return $data[$key];
    }

    /** @param array<array-key, mixed> $data */
    private static function textField(array $data, string $key): ?RawRenderedField
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_array($data[$key]) || ($data[$key] !== [] && array_is_list($data[$key]))) {
            throw self::invalid();
        }

        return RawRenderedField::fromWordPress($data[$key]);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid post or page.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
