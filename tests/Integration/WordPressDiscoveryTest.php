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
    public function testIndexAndOptionsRespectAuthenticatedIdentity(): void
    {
        $site = TestWordPress::load();
        $admin = $site->client();
        $anonymous = new SiteClient(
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
