<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;
use PHPUnit\Framework\TestCase;

final class WordPressReadTest extends TestCase
{
    public function testPublicReadAgainstDisposableWordPress(): void
    {
        $url = getenv('JOOWP_TEST_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('JOOWP_TEST_URL is not configured for a disposable loopback WordPress site.');
        }

        $host = parse_url($url, PHP_URL_HOST);
        self::assertContains($host, ['localhost', '127.0.0.1', '[::1]']);
        $config = new SiteConfig($url, allowHttp: true);
        $site = new SiteClient($config);
        $result = $site->request('GET', 'wp/v2/posts', ['per_page' => 1]);
        $posts = json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $result->status);
        self::assertIsArray($posts);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result->requestId);
    }

    public function testAdvertisedPlainPermalinkRootAgainstDisposableWordPress(): void
    {
        $url = getenv('JOOWP_TEST_PLAIN_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('JOOWP_TEST_PLAIN_URL is not configured for a disposable loopback site.');
        }

        $host = parse_url($url, PHP_URL_HOST);
        self::assertContains($host, ['localhost', '127.0.0.1', '[::1]']);
        $http = (new ClientBuilder())->withCurlTransport()->withRedirects(false)->build();
        $site = SiteClient::withDiscovery(new SiteConfig($url, allowHttp: true), $http);
        $result = $site->request('GET', 'wp/v2/posts', ['per_page' => 1]);
        $posts = json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $result->status);
        self::assertIsArray($posts);
    }
}
