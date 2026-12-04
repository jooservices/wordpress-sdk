<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

final class MediaDeletion extends Dto
{
    private function __construct(
        public readonly bool $deleted,
        public readonly MediaRecord $previous,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (($data['deleted'] ?? null) !== true || ! is_array($data['previous'] ?? null)) {
            throw new WordPressSdkException(
                'WordPress returned an invalid media deletion.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return new self(true, MediaRecord::fromWordPress($data['previous']));
    }
}
