<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Configuration;

use InvalidArgumentException;

final readonly class SiteConfig
{
    public string $restRoot;

    public function __construct(
        string $siteUrl,
        public bool $allowHttp = false,
    ) {
        $parts = parse_url($siteUrl);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('The site URL must be an absolute HTTP(S) URL.');
        }

        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'https' && ($scheme !== 'http' || ! $allowHttp)) {
            throw new InvalidArgumentException(
                'HTTPS is required unless HTTP is explicitly enabled for a disposable test site.',
            );
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('The site URL cannot contain credentials, query, or fragment.');
        }

        $this->restRoot = rtrim($siteUrl, '/') . '/wp-json/';
    }
}
