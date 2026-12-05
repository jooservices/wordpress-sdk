<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Explicit activation state for an already installed WordPress plugin. */
final class PluginStatusWrite extends Dto
{
    public function __construct(public readonly string $status)
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw new WordPressSdkException(
                'Invalid plugin activation status.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }

    /** @return array{status: string} */
    public function toBody(): array
    {
        return ['status' => $this->status];
    }
}
