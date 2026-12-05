<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Result of revoking every Application Password for one user. */
final class ApplicationPasswordBulkDeletion extends Dto
{
    private function __construct(
        public readonly bool $deleted,
        public readonly int $count,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(#[\SensitiveParameter] array $data): self
    {
        if (($data['deleted'] ?? null) !== true || ! is_int($data['count'] ?? null) || $data['count'] < 0) {
            throw new WordPressSdkException(
                'WordPress returned invalid Application Password bulk deletion data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self(true, $data['count']);
    }
}
