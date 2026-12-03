<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressDiscoveryTest extends TestCase
{
    public function testStockRestRouteMethodInventoryHasNoUnrecordedOperations(): void
    {
        $site = TestWordPress::load();
        $json = file_get_contents(dirname(__DIR__, 2) . '/resources/wordpress/' . $site->version . '-rest.json');
        self::assertIsString($json);
        $inventory = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($inventory);
        self::assertSame($site->version, $inventory['wordpress_version']);
        $routes = $site->client()->discovery()->index()->routes;
        ksort($routes, SORT_STRING);
        foreach ($routes as &$methods) {
            sort($methods, SORT_STRING);
        }
        unset($methods);

        self::assertSame($inventory['routes'], $routes);
        self::assertSame($inventory['route_count'], count($routes));
        self::assertSame($inventory['operation_count'], array_sum(array_map(count(...), $routes)));
    }

    public function testIndexAndOptionsRespectAuthenticatedIdentity(): void
    {
        $site = TestWordPress::load();
        $admin = $site->client();
        $anonymous = SiteClient::withDiscovery(
            new SiteConfig($site->url, true),
            ClientBuilder::create()->build(),
        );

        $index = $admin->discovery()->index();
        self::assertTrue($index->hasNamespace('wp/v2'));
        self::assertTrue($index->hasRoute('wp/v2/posts'));
        self::assertContains('POST', $index->methods('wp/v2/posts'));

        $adminPosts = $admin->discovery()->inspect('wp/v2/posts');
        $anonymousPosts = $anonymous->discovery()->inspect('wp/v2/posts');
        self::assertTrue($adminPosts->allows('POST'));
        self::assertFalse($anonymousPosts->allows('POST'));
        self::assertSame(['POST'], $anonymousPosts->deniedMethods());
        self::assertSame('unavailable', $admin->discovery()->inspect('wp/v2/does-not-exist')->status);
    }
}
