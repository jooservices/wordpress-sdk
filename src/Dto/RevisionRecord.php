<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress revision or autosave with its parent and raw/rendered text. */
final class RevisionRecord extends Dto
{
    /** @param array<array-key, mixed> $additional */
    private function __construct(
        public readonly int $id,
        public readonly int $parent,
        public readonly ?RawRenderedField $title,
        public readonly ?RawRenderedField $content,
        public readonly ?RawRenderedField $excerpt,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, int $expectedParent): self
    {
        $id = $data['id'] ?? null;
        $parent = $data['parent'] ?? null;
        if (! is_int($id) || $id < 1 || $parent !== $expectedParent) {
            throw self::invalid();
        }

        return new self(
            $id,
            $parent,
            self::field($data, 'title'),
            self::field($data, 'content'),
            self::field($data, 'excerpt'),
            array_diff_key($data, array_flip(['id', 'parent', 'title', 'content', 'excerpt'])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function field(array $data, string $name): ?RawRenderedField
    {
        if (! array_key_exists($name, $data)) {
            return null;
        }
        if (! is_array($data[$name]) || ($data[$name] !== [] && array_is_list($data[$name]))) {
            throw self::invalid();
        }

        return RawRenderedField::fromWordPress($data[$name]);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid revision or autosave.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
