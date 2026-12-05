<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Result of revoking one Application Password. */
final class ApplicationPasswordDeletion extends Dto
{
    private function __construct(
        public readonly bool $deleted,
        public readonly ApplicationPasswordRecord $previous,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(#[\SensitiveParameter] array $data): self
    {
        if (($data['deleted'] ?? null) !== true || ! is_array($data['previous'] ?? null)) {
            throw new WordPressSdkException(
                'WordPress returned invalid Application Password deletion data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self(true, ApplicationPasswordRecord::fromWordPress($data['previous']));
    }
}
