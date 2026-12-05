<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** One environment-dependent diagnostic returned by stock WordPress. */
final class SiteHealthDiagnostic extends Dto
{
    /** @param array<string, mixed> $badge
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $test,
        public readonly string $label,
        public readonly string $status,
        public readonly string $description,
        public readonly string $actions,
        public readonly array $badge,
        public readonly array $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        foreach (['test', 'label', 'status', 'description', 'actions'] as $field) {
            if (! is_string($data[$field] ?? null)) {
                throw new WordPressSdkException(
                    'WordPress returned an invalid Site Health diagnostic.',
                    sdkCode: 'wordpresssdk.response.invalid',
                );
            }
        }
        $badge = $data['badge'] ?? null;
        if (! is_array($badge) || ($badge !== [] && array_is_list($badge))) {
            throw new WordPressSdkException(
                'WordPress returned an invalid Site Health badge.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        $badgeFields = [];
        foreach ($badge as $key => $value) {
            if (! is_string($key)) {
                throw new WordPressSdkException(
                    'WordPress returned an invalid Site Health badge.',
                    sdkCode: 'wordpresssdk.response.invalid',
                );
            }
            $badgeFields[$key] = $value;
        }
        return new self(
            $data['test'],
            $data['label'],
            $data['status'],
            $data['description'],
            $data['actions'],
            $badgeFields,
            $data,
        );
    }
}
