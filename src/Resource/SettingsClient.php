<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\SiteSettings;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\SettingsWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read and change REST-exposed WordPress settings. */
final readonly class SettingsClient
{
    private const ROUTE = 'wp/v2/settings';

    public function __construct(private SiteClient $site)
    {
    }

    public function get(): SiteSettings
    {
        return self::record($this->site->read(self::ROUTE));
    }

    public function update(SettingsWrite $write): SiteSettings
    {
        return $this->write('POST', $write);
    }

    public function replace(SettingsWrite $write): SiteSettings
    {
        return $this->write('PUT', $write);
    }

    public function patch(SettingsWrite $write): SiteSettings
    {
        return $this->write('PATCH', $write);
    }

    private function write(string $method, SettingsWrite $write): SiteSettings
    {
        return self::record(ApiResponse::fromHttpResult(
            $this->site->request($method, self::ROUTE, body: $write->toBody()),
        ));
    }

    private static function record(ApiResponse $response): SiteSettings
    {
        $data = $response->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid site settings.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return SiteSettings::fromWordPress($data);
    }
}
