<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\SearchResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SearchClientTest extends TestCase
{
    public function testSearchResultsAreTypedAndFiltersReachTheRoute(): void
    {
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '2', 'X-WP-TotalPages' => '2'], json_encode([[
                'id' => 12, 'title' => 'Hello', 'url' => 'https://example.test/hello',
                'type' => 'post', 'subtype' => 'post', 'plugin_field' => true,
            ]], JSON_THROW_ON_ERROR)),
            new Response(200, ['X-WP-Total' => '2', 'X-WP-TotalPages' => '2'], '[{"id":"custom-id","title":"Other"}]'),
        ]);
        $search = (new SiteClient(new SiteConfig('https://example.test'), $http))->search();
        $first = $search->list(['search' => 'Hello', 'per_page' => 1, 'type' => 'post', '_fields' => 'title']);
        self::assertInstanceOf(SearchResult::class, $first->items[0]);
        self::assertSame(12, $first->items[0]->id);
        self::assertSame('Hello', $first->items[0]->title);
        self::assertSame('post', $first->items[0]->type);
        self::assertSame(true, $first->items[0]->additional['plugin_field']);
        self::assertSame(2, $first->total);
        self::assertSame(2, $first->nextPage);
        self::assertSame('custom-id', $search->page(['search' => 'Hello', 'per_page' => 1], 2)->items[0]->id);
        self::assertSame('/wp-json/wp/v2/search', $http->requests[0]->getUri()->getPath());
        self::assertSame(
            'search=Hello&per_page=1&type=post&_fields=title%2Cid',
            $http->requests[0]->getUri()->getQuery(),
        );
        self::assertStringContainsString('page=2', $http->requests[1]->getUri()->getQuery());
    }

    public function testSparseResultsAndProjectionRetainIdentity(): void
    {
        $http = new QueueClient([
            new Response(200, [], '[{"id":3}]'),
            new Response(200, [], '[{"id":4}]'),
            new Response(200, [], '[{"id":5}]'),
        ]);
        $search = (new SiteClient(new SiteConfig('https://example.test'), $http))->search();
        self::assertNull($search->list(['_fields' => ['title']])->items[0]->title);
        self::assertSame(4, $search->list(['_fields' => 'id'])->items[0]->id);
        self::assertSame(1, $search->list(['page' => '1'])->number);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[0]->getUri()->getQuery());
        self::assertSame('_fields=id', $http->requests[1]->getUri()->getQuery());
    }

    public function testInvalidInputAndMalformedResponsesFailClearly(): void
    {
        $http = new RecordingClient(new Response(200, [], '[]'));
        $search = (new SiteClient(new SiteConfig('https://example.test'), $http))->search();
        foreach ([0, -1, 'x', 1.5] as $number) {
            $this->assertError(static fn() => $search->list(['page' => $number]), 'wordpresssdk.pagination.invalid');
        }
        self::assertNull($http->request);

        foreach (
            [
            '[{"title":"No ID"}]', '[{"id":false}]', '[{"id":""}]',
            '[{"id":1,"title":false}]', '[{"id":1},false]',
            ] as $body
        ) {
            $response = new RecordingClient(new Response(200, [], $body));
            $bad = (new SiteClient(new SiteConfig('https://example.test'), $response))->search();
            $this->assertError(static fn() => $bad->list(), $body === '[{"id":1},false]'
                ? 'wordpresssdk.pagination.invalid' : 'wordpresssdk.response.invalid');
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
