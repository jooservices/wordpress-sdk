<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress returns a trashed comment or a permanent-deletion wrapper. */
final class CommentDeletion extends Dto
{
    private function __construct(
        public readonly bool $permanent,
        public readonly CommentRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (array_key_exists('deleted', $data)) {
            if ($data['deleted'] !== true || ! is_array($data['previous'] ?? null)) {
                throw self::invalid();
            }
            return new self(true, CommentRecord::fromWordPress($data['previous']));
        }
        return new self(false, CommentRecord::fromWordPress($data));
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid comment deletion.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
