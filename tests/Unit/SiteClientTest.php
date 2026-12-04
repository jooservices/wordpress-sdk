<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\SiteClient;
use PHPUnit\Framework\TestCase;

final class SiteClientTest extends TestCase
{
    public function testPublicEntryPointRetainsSiteUrl(): void
    {
        $client = new SiteClient('https://example.test');

        self::assertSame('https://example.test', $client->siteUrl);
    }
}
