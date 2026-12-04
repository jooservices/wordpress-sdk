<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

final class MediaDeletion extends Dto
{
    private function __construct(
        public readonly bool $permanent,
        public readonly MediaRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (array_key_exists('deleted', $data)) {
            if ($data['deleted'] !== true || ! is_array($data['previous'] ?? null)) {
                throw self::invalid();
            }
            return new self(true, MediaRecord::fromWordPress($data['previous']));
        }
        return new self(false, MediaRecord::fromWordPress($data));
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid media deletion.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
