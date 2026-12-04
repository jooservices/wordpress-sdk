<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress term write fields; null means the field is omitted. */
final class TermWrite extends Dto
{
    /** @param array<string, mixed>|null $meta
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly ?string $slug = null,
        public readonly ?int $parent = null,
        public readonly ?array $meta = null,
        public readonly array $additional = [],
    ) {
        if ($parent !== null && $parent < 0) {
            throw new WordPressSdkException(
                'Term parent ID cannot be negative.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        foreach (['name', 'description', 'slug', 'parent', 'meta'] as $field) {
            if ($this->{$field} !== null) {
                $body[$field] = $this->{$field};
            }
        }
        if (array_intersect_key($this->additional, $body) !== []) {
            throw new WordPressSdkException('Duplicate term field.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return array_replace($body, $this->additional);
    }
}
