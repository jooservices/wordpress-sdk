<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress returns either a trashed record or a permanent-deletion wrapper. */
final class ContentDeletion extends Dto
{
    private function __construct(
        public readonly bool $permanent,
        public readonly ContentRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $type): self
    {
        if (array_key_exists('deleted', $data)) {
            if ($data['deleted'] !== true || ! is_array($data['previous'] ?? null)) {
                throw self::invalid();
            }

            return new self(true, ContentRecord::fromWordPress($data['previous'], $type));
        }

        return new self(false, ContentRecord::fromWordPress($data, $type));
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid deletion response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
