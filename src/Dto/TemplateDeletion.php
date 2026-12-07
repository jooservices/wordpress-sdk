<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Permanent deletion of a block-theme template or part with its previous state. */
final class TemplateDeletion extends Dto
{
    private function __construct(public readonly TemplateRecord $record)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $expectedType = 'wp_template'): self
    {
        if (($data['deleted'] ?? null) !== true || ! is_array($data['previous'] ?? null)) {
            throw new WordPressSdkException(
                'Invalid template deletion response.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return new self(TemplateRecord::fromWordPress($data['previous'], $expectedType));
    }
}
