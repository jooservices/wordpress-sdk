<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress terms support permanent deletion only. */
final class TermDeletion extends Dto
{
    private function __construct(public readonly TermRecord $record)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if (($data['deleted'] ?? null) !== true || ! is_array($data['previous'] ?? null)) {
            throw new WordPressSdkException(
                'WordPress returned invalid term deletion.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self(TermRecord::fromWordPress($data['previous']));
    }
}
