<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Explicit comment fields plus WordPress-advertised extension arguments. */
final class CommentWrite extends Dto
{
    /** @param string|array<array-key, mixed>|null $content
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly string | array | null $content = null,
        public readonly ?int $post = null,
        public readonly ?int $parent = null,
        public readonly ?int $author = null,
        public readonly ?string $status = null,
        public readonly array $additional = [],
    ) {
        foreach (['post' => $post, 'parent' => $parent, 'author' => $author] as $field => $value) {
            if ($value !== null && $value < ($field === 'post' ? 1 : 0)) {
                throw new WordPressSdkException(
                    'Invalid comment ' . $field . ' ID.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
        }
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        foreach (['content', 'post', 'parent', 'author', 'status'] as $field) {
            $value = $this->{$field};
            if ($value === null) {
                continue;
            }
            if ($field === 'content' && is_array($value)) {
                if (array_keys($value) !== ['raw'] || ! is_string($value['raw'])) {
                    throw new WordPressSdkException(
                        'A comment text object must contain one raw string.',
                        sdkCode: 'wordpresssdk.request.invalid',
                    );
                }
            }
            $body[$field] = $value;
        }
        if (array_intersect_key($this->additional, $body) !== []) {
            throw new WordPressSdkException('Duplicate comment field.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return array_replace($body, $this->additional);
    }
}
