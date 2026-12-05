<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Result of deleting an inactive WordPress plugin. */
final class PluginDeletion extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly bool $deleted,
        public readonly PluginRecord $previous,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $previous = $data['previous'] ?? null;
        if (
            ($data['deleted'] ?? null) !== true || ! is_array($previous)
            || $previous === [] || array_is_list($previous)
        ) {
            throw new WordPressSdkException(
                'WordPress returned invalid plugin deletion data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self(
            true,
            PluginRecord::fromWordPress($previous),
            DefinitionFields::additional($data, ['deleted', 'previous']),
        );
    }
}
