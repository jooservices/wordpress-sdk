<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class HistoryResourceClientTest extends TestCase
{
    public function testRevisionsListGetAndDeleteUseCapabilityGatedRoutes(): void
    {
        $http = new QueueClient([
            self::options(['GET']),
            new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], '[{"id":6,"parent":4}]'),
            self::options(['GET']),
            new Response(200, [], '{"id":6,"parent":4,"content":{"raw":"First"}}'),
            self::options(['GET', 'DELETE']),
            new Response(200, [], '{"deleted":true,"previous":{"id":6,"parent":4}}'),
        ]);
        $revisions = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);

        $page = $revisions->list(['context' => 'edit', 'page' => 1]);
        self::assertSame(6, $page->items[0]->id);
        self::assertSame(1, $page->total);
        self::assertSame(['context' => 'edit', 'page' => 1], $page->filters);
        self::assertSame('First', $revisions->get(6, 'edit')->content?->raw);
        self::assertSame(6, $revisions->delete(6)->previous->id);
        self::assertSame('OPTIONS', $http->requests[0]->getMethod());
        self::assertSame('https://example.test/wp-json/wp/v2/posts/4/revisions', (string) $http->requests[0]->getUri());
        self::assertSame('GET', $http->requests[1]->getMethod());
        self::assertSame('context=edit&page=1', $http->requests[1]->getUri()->getQuery());
        self::assertSame('GET', $http->requests[3]->getMethod());
        self::assertSame('DELETE', $http->requests[5]->getMethod());
        self::assertSame('force=1', $http->requests[5]->getUri()->getQuery());
    }

    public function testAutosaveCreateListAndGetUseTypedRevisionRecords(): void
    {
        $http = new QueueClient([
            self::options(['GET', 'POST']),
            new Response(201, [], '{"id":8,"parent":4,"content":{"raw":"Autosaved"}}'),
            self::options(['GET', 'POST']),
            new Response(200, [], '[{"id":8,"parent":4}]'),
            self::options(['GET']),
            new Response(200, [], '{"id":8,"parent":4}'),
        ]);
        $autosaves = (new SiteClient(new SiteConfig('https://example.test'), $http))->pages()->autosaves(4);

        self::assertSame('Autosaved', $autosaves->create(new ContentWrite(content: 'Autosaved'))->content?->raw);
        self::assertSame(8, $autosaves->list()->items[0]->id);
        self::assertSame(8, $autosaves->get(8)->id);
        self::assertSame('POST', $http->requests[1]->getMethod());
        self::assertSame('{"content":"Autosaved"}', (string) $http->requests[1]->getBody());
        self::assertSame(
            'https://example.test/wp-json/wp/v2/pages/4/autosaves/8?context=view',
            (string) $http->requests[5]->getUri(),
        );
    }

    public function testHistoryGetRejectsDifferentReturnedId(): void
    {
        foreach (['posts', 'pages', 'blocks'] as $type) {
            $http = new QueueClient([
                self::options(['GET']),
                new Response(200, [], '{"id":8,"parent":4}'),
            ]);
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $autosaves = match ($type) {
                'posts' => $site->posts()->autosaves(4),
                'pages' => $site->pages()->autosaves(4),
                default => $site->syncedBlocks()->autosaves(4),
            };
            $this->assertSdkError(static fn() => $autosaves->get(9), 'wordpresssdk.resource.missing');
            self::assertSame('/wp-json/wp/v2/' . $type . '/4/autosaves/9', $http->requests[1]->getUri()->getPath());
        }

        $http = new QueueClient([self::options(['GET']), new Response(200, [], '{"id":8,"parent":4}')]);
        $revisions = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);
        $this->assertSdkError(static fn() => $revisions->get(9), 'wordpresssdk.resource.missing');
    }

    public function testSyncedBlockHistoryCoversSixOperationsAndPreservesMarkup(): void
    {
        $markup = '<!-- wp:paragraph --><p>Tiếng Việt <strong>đậm</strong></p><!-- /wp:paragraph -->';
        $record = json_encode(['id' => 8, 'parent' => 4, 'content' => ['raw' => $markup]], JSON_THROW_ON_ERROR);
        $http = new QueueClient([
            self::options(['GET', 'POST']), new Response(201, [], $record),
            self::options(['GET', 'POST']), new Response(200, [], '[' . $record . ']'),
            self::options(['GET']), new Response(200, [], $record),
            self::options(['GET']), new Response(200, [], '[' . $record . ']'),
            self::options(['GET']), new Response(200, [], $record),
            self::options(['GET', 'DELETE']), new Response(200, [], json_encode([
                'deleted' => true, 'previous' => ['id' => 8, 'parent' => 4, 'content' => ['raw' => $markup]],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $blocks = (new SiteClient(new SiteConfig('https://example.test'), $http))->syncedBlocks();
        $autosaves = $blocks->autosaves(4);
        $revisions = $blocks->revisions(4);

        self::assertSame($markup, $autosaves->create(new ContentWrite(content: $markup))->content?->raw);
        self::assertSame($markup, $autosaves->list()->items[0]->content?->raw);
        self::assertSame($markup, $autosaves->get(8, 'edit')->content?->raw);
        self::assertSame($markup, $revisions->list()->items[0]->content?->raw);
        self::assertSame($markup, $revisions->get(8, 'edit')->content?->raw);
        self::assertSame($markup, $revisions->delete(8)->previous->content?->raw);
        self::assertCount(12, $http->requests);
        foreach (
            [
                1 => ['POST', '/wp-json/wp/v2/blocks/4/autosaves'],
                3 => ['GET', '/wp-json/wp/v2/blocks/4/autosaves'],
                5 => ['GET', '/wp-json/wp/v2/blocks/4/autosaves/8'],
                7 => ['GET', '/wp-json/wp/v2/blocks/4/revisions'],
                9 => ['GET', '/wp-json/wp/v2/blocks/4/revisions/8'],
                11 => ['DELETE', '/wp-json/wp/v2/blocks/4/revisions/8'],
            ] as $index => [$method, $path]
        ) {
            self::assertSame($method, $http->requests[$index]->getMethod());
            self::assertSame($path, $http->requests[$index]->getUri()->getPath());
        }
    }

    public function testSyncedBlockHistoryRejectsInvalidParentAndWrongResponseParent(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertSdkError(static fn() => $site->syncedBlocks()->revisions(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(static fn() => $site->syncedBlocks()->autosaves(0), 'wordpresssdk.request.invalid');
        self::assertNull($http->request);

        $http = new QueueClient([self::options(['GET']), new Response(200, [], '{"id":8,"parent":5}')]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertSdkError(
            static fn() => $site->syncedBlocks()->autosaves(4)->get(8),
            'wordpresssdk.response.invalid',
        );
    }

    public function testNumericStringPageIsAccepted(): void
    {
        $http = new QueueClient([self::options(['GET']), new Response(200, [], '[]')]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);

        self::assertSame(2, $client->list(['page' => '2'])->number);
        self::assertSame('page=2', $http->requests[1]->getUri()->getQuery());
    }

    public function testInvalidIdsAndPagesFailBeforeNetwork(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertSdkError(static fn() => $site->posts()->revisions(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(static fn() => $site->pages()->autosaves(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(static fn() => $site->posts()->revisions(4)->get(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(
            static fn() => $site->pages()->autosaves(4)->list(['page' => 0]),
            'wordpresssdk.pagination.invalid',
        );
        $this->assertSdkError(
            static fn() => $site->posts()->revisions(4)->list(['page' => 'bad']),
            'wordpresssdk.pagination.invalid',
        );
        self::assertNull($http->request);
    }

    public function testCapabilityFailureKeepsAbsenceAndPermissionDistinct(): void
    {
        foreach (
            [
                [new Response(404, [], '{"code":"rest_no_route"}'), 'wordpresssdk.route.unavailable'],
                [new Response(401, [], '{"code":"rest_not_logged_in"}'), 'wordpresssdk.auth.unauthorized'],
                [new Response(403, [], '{"code":"rest_forbidden"}'), 'wordpresssdk.auth.forbidden'],
            ] as [$response, $expected]
        ) {
            $http = new RecordingClient($response);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);
            $this->assertSdkError(static fn() => $client->list(), $expected);
            self::assertSame('OPTIONS', $http->request?->getMethod());
        }

        $http = new RecordingClient(self::options(['GET']));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->autosaves(4);
        $this->assertSdkError(
            static fn() => $client->create(new ContentWrite(content: 'No POST')),
            'wordpresssdk.route.unavailable',
        );
        self::assertSame('OPTIONS', $http->request?->getMethod());
    }

    public function testMalformedHistoryResponsesAreRejected(): void
    {
        $http = new QueueClient([self::options(['GET']), new Response(200, [], 'true')]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);
        $this->assertSdkError(static fn() => $client->get(6), 'wordpresssdk.response.invalid');

        $http = new QueueClient([self::options(['GET']), new Response(200, [], '[{"id":6,"parent":5}]')]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);
        $this->assertSdkError(static fn() => $client->list(), 'wordpresssdk.response.invalid');

        $http = new QueueClient([self::options(['GET', 'DELETE']), new Response(200, [], 'true')]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->posts()->revisions(4);
        $this->assertSdkError(static fn() => $client->delete(6), 'wordpresssdk.response.invalid');
    }

    /** @param list<string> $methods */
    private static function options(array $methods): Response
    {
        return new Response(200, ['Allow' => implode(', ', $methods)], json_encode([
            'methods' => $methods,
            'endpoints' => [['methods' => $methods]],
        ], JSON_THROW_ON_ERROR));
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
