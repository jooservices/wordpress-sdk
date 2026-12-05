<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Exact rendered HTML supplied by WordPress, with optional registered fields. */
final class BlockRenderResult extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $rendered,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $rendered = $data['rendered'] ?? null;
        if (! is_string($rendered)) {
            throw new WordPressSdkException(
                'WordPress returned invalid block renderer data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self($rendered, DefinitionFields::additional($data, ['rendered']));
    }
}
