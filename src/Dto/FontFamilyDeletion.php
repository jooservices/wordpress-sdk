<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

final class FontFamilyDeletion extends Dto
{
    private function __construct(
        public readonly bool $deleted,
        public readonly FontFamilyRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (($data['deleted'] ?? null) === true) {
            if (! is_array($data['previous'] ?? null)) {
                throw self::invalid();
            }
            return new self(true, FontFamilyRecord::fromWordPress($data['previous']));
        }
        if (isset($data['id'])) {
            return new self(false, FontFamilyRecord::fromWordPress($data));
        }
        throw self::invalid();
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-family deletion.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
