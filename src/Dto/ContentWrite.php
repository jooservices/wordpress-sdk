<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Explicit common write fields; additional holds documented WordPress type-specific fields. */
final class ContentWrite extends Dto
{
    /** @param array<string, mixed> $additional */
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $content = null,
        public readonly ?string $excerpt = null,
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
}
