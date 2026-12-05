<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\SiteSettings;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read REST-exposed WordPress settings; write operations are a separate ticket. */
final readonly class SettingsClient
{
    private const ROUTE = 'wp/v2/settings';

    public function __construct(private SiteClient $site)
    {
    }

    public function get(): SiteSettings
    {
        $data = $this->site->read(self::ROUTE)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid site settings.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return SiteSettings::fromWordPress($data);
    }
}
