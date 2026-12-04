<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Configuration;

use InvalidArgumentException;

final readonly class SiteConfig
{
    public string $restRoot;
    public string $siteUrl;

    public function __construct(
        string $siteUrl,
        public bool $allowHttp = false,
        ?string $discoveredRestRoot = null,
        public float $timeoutSeconds = 30.0,
        public float $connectTimeout = 10.0,
        public int $retryAttempts = 1,
    ) {
        if (
            ! is_finite($timeoutSeconds) || $timeoutSeconds <= 0.0
            || ! is_finite($connectTimeout) || $connectTimeout <= 0.0
            || $retryAttempts < 1
        ) {
            throw new InvalidArgumentException('Timeouts must be positive and retry attempts must be at least one.');
        }
        $parts = parse_url($siteUrl);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('The site URL must be an absolute HTTP(S) URL.');
        }
        self::assertAllowedSiteParts($parts, $allowHttp);

        $this->siteUrl = rtrim($siteUrl, '/');
        if ($discoveredRestRoot !== null && ! self::sameOrigin($this->siteUrl, $discoveredRestRoot)) {
            throw new InvalidArgumentException('The discovered REST root must use the site origin.');
        }
        $root = $discoveredRestRoot ?? $this->siteUrl . '/wp-json/';
        $this->restRoot = str_contains($root, '?') ? $root : rtrim($root, '/') . '/';
    }

    public function withDiscoveredRestRoot(string $restRoot): self
    {
        return new self(
            $this->siteUrl,
            $this->allowHttp,
            $restRoot,
            $this->timeoutSeconds,
            $this->connectTimeout,
            $this->retryAttempts,
        );
    }

    public function isSameOrigin(string $url): bool
    {
        return self::sameOrigin($this->siteUrl, $url);
    }

    private static function sameOrigin(string $siteUrl, string $restRoot): bool
    {
        $expected = parse_url($siteUrl);
        $actual = parse_url($restRoot);

        return $expected !== false && $actual !== false
            && isset($expected['scheme'], $expected['host'], $actual['scheme'], $actual['host'])
            && strtolower($actual['scheme']) === strtolower($expected['scheme'])
            && strtolower($actual['host']) === strtolower($expected['host'])
            && self::effectivePort($actual) === self::effectivePort($expected)
            && ! isset($actual['user']) && ! isset($actual['pass']) && ! isset($actual['fragment']);
    }

    /** @param array<string, int|string> $parts */
    private static function assertAllowedSiteParts(array $parts, bool $allowHttp): void
    {
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'https' && ($scheme !== 'http' || ! $allowHttp)) {
            throw new InvalidArgumentException(
                'HTTPS is required unless HTTP is explicitly enabled for a disposable test site.',
            );
        }

        if (
            $scheme === 'http'
            && ! in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '[::1]'], true)
        ) {
            throw new InvalidArgumentException('HTTP is allowed only for a loopback test site.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('The site URL cannot contain credentials, query, or fragment.');
        }
    }

    /** @param array<string, int|string> $parts */
    private static function effectivePort(array $parts): int
    {
        return (int) ($parts['port'] ?? (strtolower((string) $parts['scheme']) === 'https' ? 443 : 80));
    }
}
