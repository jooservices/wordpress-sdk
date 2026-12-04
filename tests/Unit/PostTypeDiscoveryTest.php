<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\PostTypeRoute;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PostTypeDiscoveryTest extends TestCase
{
    public function testCustomTypeRouteAndTypedWriteUseAdvertisedNamespaceAndBase(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"slug":"sdk_book","rest_namespace":"sdk/v1","rest_base":"library-items"}'),
            new Response(
                200,
                ['Allow' => 'GET, POST'],
                '{"methods":["GET","POST"],"endpoints":[{"methods":["GET","POST"]}]}'
            ),
            new Response(201, [], '{"id":5,"type":"sdk_book","status":"draft"}'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);

        $client = $site->postType('sdk_book');
        $created = $client->create(new ContentWrite(title: 'Book', status: 'draft'));

        self::assertSame('sdk_book', $created->type);
        self::assertSame(5, $created->id);
        self::assertSame('https://example.test/wp-json/wp/v2/types/sdk_book', (string) $http->requests[0]->getUri());
        self::assertSame('https://example.test/wp-json/sdk/v1/library-items', (string) $http->requests[1]->getUri());
        self::assertSame('OPTIONS', $http->requests[1]->getMethod());
        self::assertSame('https://example.test/wp-json/sdk/v1/library-items', (string) $http->requests[2]->getUri());
        self::assertSame('POST', $http->requests[2]->getMethod());
    }

    public function testInvalidTypeKeyIsRejectedBeforeNetwork(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertSdkError(static fn() => $site->postType('../other'), 'wordpresssdk.request.invalid');
        self::assertNull($http->request);
    }

    public function testMalformedTypeAndUnavailableRouteFailExplicitly(): void
    {
        $site = new SiteClient(new SiteConfig('https://example.test'), new RecordingClient(
            new Response(200, [], '[]'),
        ));
        $this->assertSdkError(static fn() => $site->postType('sdk_book'), 'wordpresssdk.discovery.invalid');

        $http = new QueueClient([
            new Response(200, [], '{"slug":"sdk_book","rest_namespace":"sdk/v1","rest_base":"library-items"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertSdkError(static fn() => $site->postType('sdk_book'), 'wordpresssdk.route.unavailable');
        self::assertCount(2, $http->requests);

        $site = new SiteClient(new SiteConfig('https://example.test'), new RecordingClient(
            new Response(200, [], 'true'),
        ));
        $this->assertSdkError(static fn() => $site->postType('sdk_book'), 'wordpresssdk.discovery.invalid');
    }

    public function testTypeWhoseCollectionDoesNotAdvertiseGetIsUnavailable(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"slug":"sdk_book","rest_namespace":"sdk/v1","rest_base":"library-items"}'),
            new Response(200, [], '{"methods":["POST"]}'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);

        $this->assertSdkError(static fn() => $site->postType('sdk_book'), 'wordpresssdk.route.unavailable');
        self::assertCount(2, $http->requests);
    }

    public function testMalformedAdvertisedRouteCannotBeUsed(): void
    {
        foreach (
            [
                ['slug' => 'other', 'rest_namespace' => 'sdk/v1', 'rest_base' => 'books'],
                ['slug' => 'sdk_book', 'rest_namespace' => null, 'rest_base' => 'books'],
                ['slug' => 'sdk_book', 'rest_namespace' => 'sdk/../v1', 'rest_base' => 'books'],
                ['slug' => 'sdk_book', 'rest_namespace' => 'sdk/v1', 'rest_base' => 'books..old'],
            ] as $data
        ) {
            $this->assertSdkError(
                static fn() => PostTypeRoute::fromWordPress($data, 'sdk_book'),
                'wordpresssdk.discovery.invalid',
            );
        }
    }

    private function assertSdkError(callable $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected an SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
