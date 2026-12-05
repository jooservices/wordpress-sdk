<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A WordPress search hit; additional fields remain available to callers. */
final class SearchResult extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly int|string $id,
        public readonly ?string $title,
        public readonly ?string $url,
        public readonly ?string $type,
        public readonly ?string $subtype,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if ((! is_int($id) && ! is_string($id)) || $id === '') {
            throw new WordPressSdkException(
                'WordPress returned invalid search result ID.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return new self(
            $id,
            DefinitionFields::text($data, 'title'),
            DefinitionFields::text($data, 'url'),
            DefinitionFields::text($data, 'type'),
            DefinitionFields::text($data, 'subtype'),
            DefinitionFields::additional($data, ['id', 'title', 'url', 'type', 'subtype']),
        );
    }
}
