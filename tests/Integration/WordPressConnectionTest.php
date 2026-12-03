<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressConnectionTest extends TestCase
{
    public function testAuthenticatedCurrentUserReadAgainstDisposableWordPress(): void
    {
        $site = TestWordPress::load();
        $client = $site->client();
        $response = $client->request('GET', 'wp/v2/users/me');

        self::assertSame(200, $response->status);
        self::assertIsArray($response->data);
        self::assertSame($site->user, $response->data['slug']);
    }
}
