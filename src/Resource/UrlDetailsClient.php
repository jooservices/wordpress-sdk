<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\UrlDetailsRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** WordPress Block Editor URL metadata through its stock REST endpoint. */
final readonly class UrlDetailsClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function get(string $url): UrlDetailsRecord
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (
            filter_var($url, FILTER_VALIDATE_URL) === false
            || ! is_string($scheme)
            || ! in_array(strtolower($scheme), ['http', 'https'], true)
        ) {
            throw new WordPressSdkException('Invalid URL.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $data = $this->site->read('wp-block-editor/v1/url-details', ['url' => $url])->data;
        if (! is_array($data)) {
            throw new WordPressSdkException(
                'Invalid URL details response.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return UrlDetailsRecord::fromWordPress($data);
    }
}
