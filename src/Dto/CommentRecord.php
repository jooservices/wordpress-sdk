<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Typed comment identity and relationships; extension fields are retained. */
final class CommentRecord extends Dto
{
    /** @param array<array-key, mixed> $additional */
    private function __construct(
        public readonly int $id,
        public readonly ?int $post,
        public readonly ?int $parent,
        public readonly ?int $author,
        public readonly ?string $authorName,
        public readonly ?string $status,
        public readonly ?string $type,
        public readonly ?string $link,
        public readonly ?RawRenderedField $content,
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
        $content = $data['content'] ?? null;
        if ($content !== null && (! is_array($content) || ($content !== [] && array_is_list($content)))) {
            throw self::invalid();
        }
        return new self(
            $id,
            self::integer($data, 'post'),
            self::integer($data, 'parent'),
            self::integer($data, 'author'),
            self::string($data, 'author_name'),
            self::string($data, 'status'),
            self::string($data, 'type'),
            self::string($data, 'link'),
            is_array($content) ? RawRenderedField::fromWordPress($content) : null,
            array_diff_key($data, array_flip([
                'id', 'post', 'parent', 'author', 'author_name', 'status', 'type', 'link', 'content',
            ])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function integer(array $data, string $key): ?int
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_int($data[$key]) || $data[$key] < 0) {
            throw self::invalid();
        }
        return $data[$key];
    }

    /** @param array<array-key, mixed> $data */
    private static function string(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_string($data[$key])) {
            throw self::invalid();
        }
        return $data[$key];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid comment data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
