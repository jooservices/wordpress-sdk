<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ContentResourceClientTest extends TestCase
{
    public function testPostsAndPagesUseTheirOwnRoutesAndTypedResponses(): void
    {
        foreach (
            [
                ['posts', 'post', 'posts'],
                ['pages', 'page', 'pages'],
                ['syncedBlocks', 'wp_block', 'blocks'],
                ['navigations', 'wp_navigation', 'navigation'],
            ] as [$resource, $type, $route]
        ) {
            $http = new RecordingClient(new Response(201, [], json_encode([
                'id' => 8,
                'type' => $type,
                'status' => 'draft',
                'content' => ['raw' => '<!-- wp:paragraph -->'],
            ], JSON_THROW_ON_ERROR)));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $created = $site->{$resource}()->create(new ContentWrite(title: 'Hello', status: 'draft'));
            self::assertSame(8, $created->id);
            self::assertSame($type, $created->type);
            self::assertInstanceOf(RawRenderedField::class, $created->content);
            self::assertSame('<!-- wp:paragraph -->', $created->content->raw);
            self::assertNotNull($http->request);
            self::assertSame('POST', $http->request->getMethod());
            self::assertSame('https://example.test/wp-json/wp/v2/' . $route, (string) $http->request->getUri());
            self::assertSame('{"title":"Hello","status":"draft"}', (string) $http->request->getBody());

            $http = new RecordingClient(new Response(200, [], '{"id":8,"type":"' . $type . '"}'));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            self::assertSame(8, $site->{$resource}()->get(8, 'edit')->id);
            self::assertNotNull($http->request);
            self::assertSame(
                'https://example.test/wp-json/wp/v2/' . $route . '/8?context=edit',
                (string) $http->request->getUri(),
            );

            foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $operation => $method) {
                $http = new RecordingClient(new Response(
                    200,
                    [],
                    '{"id":8,"type":"' . $type . '","status":"publish"}',
                ));
                $site = new SiteClient(new SiteConfig('https://example.test'), $http);
                $updated = $site->{$resource}()->{$operation}(8, new ContentWrite(status: 'publish'));
                self::assertSame('publish', $updated->status);
                self::assertNotNull($http->request);
                self::assertSame($method, $http->request->getMethod());
                self::assertSame(
                    'https://example.test/wp-json/wp/v2/' . $route . '/8',
                    (string) $http->request->getUri(),
                );
            }

            $http = new RecordingClient(new Response(
                200,
                [],
                '{"deleted":true,"previous":{"id":8,"type":"' . $type . '"}}',
            ));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            self::assertTrue($site->{$resource}()->delete(8, force: true)->permanent);
            self::assertNotNull($http->request);
            self::assertSame('DELETE', $http->request->getMethod());
            self::assertSame(
                'https://example.test/wp-json/wp/v2/' . $route . '/8?force=1',
                (string) $http->request->getUri(),
            );

            $http = new RecordingClient(new Response(
                200,
                [],
                '{"id":8,"type":"' . $type . '","status":"trash"}',
            ));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            self::assertFalse($site->{$resource}()->delete(8)->permanent);
            self::assertNotNull($http->request);
            self::assertSame(
                'https://example.test/wp-json/wp/v2/' . $route . '/8',
                (string) $http->request->getUri(),
            );
        }
    }

    public function testDeleteRejectsInvalidIdBeforeNetwork(): void
    {
        foreach (['posts', 'pages', 'syncedBlocks', 'navigations'] as $resource) {
            $http = new RecordingClient(new Response(200, [], '{}'));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            try {
                $site->{$resource}()->delete(0, force: true);
                self::fail('Expected an invalid content ID.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
                self::assertNull($http->request);
            }
        }
    }

    public function testTypedPageMapsItemsAndKeepsFiltersAndMetadata(): void
    {
        foreach (['posts' => 'post', 'pages' => 'page'] as $resource => $type) {
            $http = new RecordingClient(new Response(
                200,
                ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'],
                '[{"id":3,"type":"' . $type . '","title":{"rendered":"Hello"}}]',
            ));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $page = $site->{$resource}()->page(['include' => [3], 'per_page' => 1]);

            self::assertSame(3, $page->items[0]->id);
            self::assertSame('Hello', $page->items[0]->title?->rendered);
            self::assertSame(1, $page->total);
            self::assertSame(['include' => [3], 'per_page' => 1], $page->filters);
            self::assertSame(
                'https://example.test/wp-json/wp/v2/' . $resource . '?include%5B0%5D=3&per_page=1&page=1',
                (string) $http->request?->getUri(),
            );
        }
    }

    public function testSyncedBlockCollectionPreservesRawMarkupAndExtensionFields(): void
    {
        $markup = '<!-- wp:paragraph --><p>Tiếng Việt <strong>đậm</strong></p><!-- /wp:paragraph -->';
        $http = new RecordingClient(new Response(
            200,
            ['X-WP-Total' => '1'],
            json_encode([[
                'id' => 12,
                'type' => 'wp_block',
                'title' => ['raw' => 'Reusable'],
                'content' => ['raw' => $markup],
                'wp_pattern_sync_status' => 'fully',
            ]], JSON_THROW_ON_ERROR),
        ));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $result = $site->syncedBlocks()->list(['context' => 'edit', 'include' => [12]]);

        self::assertSame(1, $result->total);
        self::assertCount(1, $result->items);
        self::assertSame('wp_block', $result->items[0]->type);
        self::assertSame($markup, $result->items[0]->content?->raw);
        self::assertNull($result->items[0]->content->rendered);
        self::assertSame('fully', $result->items[0]->additional['wp_pattern_sync_status']);
        self::assertSame(
            'https://example.test/wp-json/wp/v2/blocks?context=edit&include%5B0%5D=12',
            (string) $http->request?->getUri(),
        );
    }

    public function testNavigationListPreservesBlockMarkupAndProjectedIdentity(): void
    {
        $markup = '<!-- wp:navigation-link {"label":"Ví dụ","url":"https://example.org"} /-->';
        $http = new RecordingClient(new Response(
            200,
            ['X-WP-Total' => '1'],
            json_encode([[
                'id' => 42,
                'type' => 'wp_navigation',
                'content' => ['raw' => $markup, 'block_version' => 1],
                'template' => 'theme//header',
            ]], JSON_THROW_ON_ERROR),
        ));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $list = $site->navigations()->list(['context' => 'edit', '_fields' => 'content,template']);

        self::assertSame(1, $list->total);
        self::assertSame('wp_navigation', $list->items[0]->type);
        self::assertSame($markup, $list->items[0]->content?->raw);
        self::assertSame(1, $list->items[0]->content->additional['block_version']);
        self::assertSame('theme//header', $list->items[0]->additional['template']);
        self::assertSame('context=edit&_fields=content%2Ctemplate%2Cid', $http->request?->getUri()->getQuery());
    }

    public function testSyncedBlockRejectsWrongResponseTypeAndMalformedRawContent(): void
    {
        foreach (
            [
                ['id' => 12, 'type' => 'post'],
                ['id' => 12, 'type' => 'wp_block', 'content' => ['raw' => false]],
            ] as $body
        ) {
            $http = new RecordingClient(new Response(200, [], json_encode($body, JSON_THROW_ON_ERROR)));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            try {
                $site->syncedBlocks()->get(12, 'edit');
                self::fail('Expected malformed synced block response to fail.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }

    public function testTypedPageKeepsItsRequiredIdWhenFieldsAreProjected(): void
    {
        foreach (['title', ['title'], 'title,id', ['title', 'id']] as $projection) {
            $http = new RecordingClient(new Response(200, [], '[{"id":3,"title":{"rendered":"Hello"}}]'));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $filters = ['_fields' => $projection];
            $page = $site->posts()->page($filters);

            self::assertSame(3, $page->items[0]->id);
            self::assertSame('Hello', $page->items[0]->title?->rendered);
            self::assertSame($filters, $page->filters);
            self::assertNotNull($http->request);
            parse_str($http->request->getUri()->getQuery(), $sent);
            self::assertSame(
                is_string($projection) ? 'title,id' : ['title', 'id'],
                $sent['_fields'] ?? null,
            );
        }
    }

    public function testOneShotListAcceptsOffsetAndPageFilters(): void
    {
        $http = new RecordingClient(new Response(200, ['X-WP-Total' => '2'], '[{"id":9,"type":"post"}]'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $filters = ['offset' => 1, 'per_page' => 1, 'page' => 1, '_fields' => 'title'];
        $result = $site->posts()->list($filters);

        self::assertSame(9, $result->items[0]->id);
        self::assertSame(1, $result->number);
        self::assertSame(2, $result->total);
        self::assertSame($filters, $result->filters);
        self::assertNotNull($http->request);
        parse_str($http->request->getUri()->getQuery(), $sent);
        self::assertSame(['offset' => '1', 'per_page' => '1', 'page' => '1', '_fields' => 'title,id'], $sent);

        $http = new RecordingClient(new Response(200, [], '[]'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        self::assertSame(2, $site->posts()->list(['page' => '2'])->number);
        self::assertSame('page=2', $http->request?->getUri()->getQuery());

        $http = new RecordingClient(new Response(200, [], '[]'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        try {
            $site->posts()->list(['page' => 0]);
            self::fail('Expected invalid page number.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            self::assertNull($http->request);
        }
    }

    public function testItemReadExposesPasswordExcerptLengthAndFieldProjection(): void
    {
        $http = new RecordingClient(new Response(200, [], '{"id":8,"excerpt":{"rendered":"Short"}}'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $record = $site->posts()->get(8, 'view', password: 'secret', excerptLength: 3, fields: ['excerpt']);

        self::assertSame(8, $record->id);
        self::assertSame('Short', $record->excerpt?->rendered);
        self::assertNotNull($http->request);
        parse_str($http->request->getUri()->getQuery(), $sent);
        self::assertSame([
            'context' => 'view',
            'password' => 'secret',
            'excerpt_length' => '3',
            '_fields' => ['excerpt', 'id'],
        ], $sent);
    }

    public function testInvalidIdsAndMalformedResponsesFailWithStableCodes(): void
    {
        $http = new RecordingClient(new Response(200, [], 'true'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        try {
            $site->posts()->get(0);
            self::fail('Expected invalid ID.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            self::assertNull($http->request);
        }

        foreach (['create', 'delete'] as $operation) {
            $http = new RecordingClient(new Response(200, [], 'true'));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            try {
                if ($operation === 'create') {
                    $site->posts()->create(new ContentWrite(title: 'Hello'));
                } else {
                    $site->posts()->delete(3);
                }
                self::fail('Expected invalid response.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }
}
