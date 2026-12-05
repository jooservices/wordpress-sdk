<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress returns either a trashed item or a permanent-deletion wrapper. */
final class MenuItemDeletion extends Dto
{
    private function __construct(
        public readonly bool $permanent,
        public readonly MenuItemRecord $record,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (array_key_exists('deleted', $data)) {
            if ($data['deleted'] !== true || ! is_array($data['previous'] ?? null)) {
                throw new WordPressSdkException(
                    'WordPress returned invalid menu item deletion.',
                    sdkCode: 'wordpresssdk.response.invalid',
                );
            }
            return new self(true, MenuItemRecord::fromWordPress($data['previous']));
        }
        return new self(false, MenuItemRecord::fromWordPress($data));
    }
}
