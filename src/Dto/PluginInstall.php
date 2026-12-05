<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Explicit WordPress.org plugin installation request. */
final class PluginInstall extends Dto
{
    public function __construct(
        public readonly string $slug,
        public readonly string $status = 'inactive',
    ) {
        if (preg_match('/^[a-z0-9_-]+$/D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid plugin directory slug.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if (! in_array($status, ['inactive', 'active'], true)) {
            throw new WordPressSdkException(
                'Invalid plugin activation status.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }

    /** @return array{slug: string, status: string} */
    public function toBody(): array
    {
        return ['slug' => $this->slug, 'status' => $this->status];
    }
}
