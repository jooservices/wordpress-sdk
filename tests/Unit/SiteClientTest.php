<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SiteClientTest extends TestCase
{
    public function testPublicEntryPointRetainsSiteUrl(): void
    {
        $client = new SiteClient('https://example.test');

        self::assertSame('https://example.test', $client->siteUrl);
    }

    public function testTwoSitesKeepSeparateRootsAndTransports(): void
    {
        $firstHttp = new RecordingClient(new Response(200, [], '{"site":1}'));
        $secondHttp = new RecordingClient(new Response(200, [], '{"site":2}'));
        $first = new SiteClient(new SiteConfig('https://first.test/blog'), $firstHttp);
        $second = new SiteClient(new SiteConfig('https://second.test'), $secondHttp);

        self::assertSame('{"site":1}', $first->request('GET', 'wp/v2/posts')->body);
        self::assertSame('{"site":2}', $second->request('GET', 'wp/v2/posts')->body);
        self::assertSame('https://first.test/blog/wp-json/wp/v2/posts', (string) $firstHttp->request?->getUri());
        self::assertSame('https://second.test/wp-json/wp/v2/posts', (string) $secondHttp->request?->getUri());
    }

    public function testDiscoveryUsesAdvertisedAlternateRoot(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '<https://example.test/blog/?rest_route=/>; rel="https://api.w.org/"',
        ], '{}'));
        $site = SiteClient::withDiscovery(new SiteConfig('https://example.test/blog'), $http);

        self::assertSame('https://example.test/blog', $site->siteUrl);
        $site->request('GET', 'wp/v2/posts');
        self::assertSame('https://example.test/blog/?rest_route=/wp/v2/posts', (string) $http->request?->getUri());
    }

    public function testDefaultTransportAcceptsSafeRetryConfiguration(): void
    {
        $site = new SiteClient(new SiteConfig('https://example.test', retryAttempts: 2));

        self::assertSame('https://example.test', $site->siteUrl);
    }
}
