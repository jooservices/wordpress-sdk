<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Explicit common write fields; additional holds documented WordPress type-specific fields. */
final class ContentWrite extends Dto
{
    /**
     * @param array<array-key, mixed>|string|null $title
     * @param array<array-key, mixed>|string|null $content
     * @param array<array-key, mixed>|string|null $excerpt
     * @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly string | array | null $title = null,
        public readonly string | array | null $content = null,
        public readonly string | array | null $excerpt = null,
        public readonly ?string $status = null,
        public readonly ?string $slug = null,
        public readonly array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        $commonFields = ['title', 'content', 'excerpt', 'status', 'slug'];
        foreach ($commonFields as $field) {
            if ($this->{$field} !== null) {
                if (in_array($field, ['title', 'content', 'excerpt'], true) && is_array($this->{$field})) {
                    self::assertRawField($this->{$field});
                }
                $body[$field] = $this->{$field};
            }
        }
        foreach ($this->additional as $field => $value) {
            if (in_array($field, $commonFields, true)) {
                throw new WordPressSdkException(
                    'A content field was supplied twice.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            $body[$field] = $value;
        }

        return $body;
    }

    /** @param array<array-key, mixed> $value */
    private static function assertRawField(array $value): void
    {
        if (array_keys($value) !== ['raw'] || ! is_string($value['raw'])) {
            throw new WordPressSdkException(
                'A content text object must contain one raw string.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }
}
