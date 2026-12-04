<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\TagWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TagsClientTest extends TestCase
{
    public function testSevenOperationsUseStockRoutesAndTypedPaging(): void
    {
        $http = new QueueClient([
            self::record(201, 5),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5,"taxonomy":"post_tag"}]'),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5}]'),
            self::record(200, 5), self::record(200, 5), self::record(200, 5), self::record(200, 5),
            new Response(200, [], '{"deleted":true,"previous":{"id":5,"taxonomy":"post_tag"}}'),
        ]);
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags();
        self::assertSame(5, $terms->create(new TagWrite(name: 'News'))->id);
        self::assertSame('/wp-json/wp/v2/tags', $http->requests[0]->getUri()->getPath());
        self::assertSame('{"name":"News"}', (string) $http->requests[0]->getBody());
        self::assertSame(2, $terms->list(['page' => '2', '_fields' => 'name'])->number);
        self::assertSame('page=2&_fields=name%2Cid', $http->requests[1]->getUri()->getQuery());
        self::assertSame(5, $terms->page(['_fields' => ['name']], 1)->items[0]->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[2]->getUri()->getQuery());
        self::assertSame(5, $terms->get(5, 'edit', 'name')->id);
        self::assertSame('context=edit&_fields=name%2Cid', $http->requests[3]->getUri()->getQuery());
        self::assertSame(5, $terms->update(5, new TagWrite(description: 'One'))->id);
        self::assertSame(5, $terms->replace(5, new TagWrite(description: 'Two'))->id);
        self::assertSame(5, $terms->patch(5, new TagWrite(description: 'Three'))->id);
        self::assertSame(['POST', 'PUT', 'PATCH'], array_map(
            static fn($request): string => $request->getMethod(),
            array_slice($http->requests, 4, 3),
        ));
        self::assertSame(5, $terms->delete(5)->record->id);
        self::assertSame('force=1', $http->requests[7]->getUri()->getQuery());
    }

    public function testProjectionAndMatchingBodyId(): void
    {
        $http = new QueueClient([self::record(200, 7), self::record(200, 7), self::record(200, 7)]);
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags();
        self::assertSame(7, $terms->get(7, fields: ['name'])->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[0]->getUri()->getQuery());
        self::assertSame(7, $terms->update(7, new TagWrite(additional: ['id' => 7]))->id);
        self::assertSame(7, $terms->get(7, fields: 'id,name')->id);
        self::assertSame('context=view&_fields=id%2Cname', $http->requests[2]->getUri()->getQuery());
    }

    public function testOffsetWindowUsesStockFilterWithoutPageNavigation(): void
    {
        $http = new RecordingClient(new Response(200, [
            'X-WP-Total' => '2',
            'X-WP-TotalPages' => '1',
            'Link' => '<https://example.test/wp-json/wp/v2/tags?offset=0&page=1>; rel="prev"',
        ], '[{"id":7,"taxonomy":"post_tag"}]'));
        $page = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags()->list(['offset' => 1]);
        self::assertSame(7, $page->items[0]->id);
        self::assertNull($page->previousPage);
        self::assertSame('offset=1', $http->request?->getUri()->getQuery());
    }

    public function testValidationAndMalformedResponses(): void
    {
        $http = new RecordingClient(self::record(200, 5));
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags();
        $this->assertError(static fn() => $terms->get(0), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => $terms->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertError(static fn() => $terms->list(['page' => 'bad']), 'wordpresssdk.pagination.invalid');
        foreach (['update', 'replace', 'patch'] as $method) {
            $this->assertError(
                static fn() => $terms->{$method}(5, new TagWrite(additional: ['id' => 6])),
                'wordpresssdk.request.invalid',
            );
        }
        self::assertNull($http->request);
        $http = new RecordingClient(new Response(200, [], 'true'));
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags();
        $this->assertError(static fn() => $terms->get(1), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $terms->delete(1), 'wordpresssdk.response.invalid');
    }

    public function testUnavailableRouteUsesSharedError(): void
    {
        $http = new RecordingClient(new Response(404, [], '{"code":"rest_no_route","message":"Not found"}'));
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->tags();
        $this->assertError(static fn() => $terms->list(), 'wordpresssdk.route.unavailable');
    }

    public function testTagWriteHasNoParentAndReusesTermBodyMapping(): void
    {
        self::assertSame([], (new TagWrite())->toBody());
        self::assertSame([
            'name' => 'News', 'description' => 'Recent', 'slug' => 'news',
            'meta' => ['colour' => 'red'], 'id' => 3,
        ], (new TagWrite('News', 'Recent', 'news', ['colour' => 'red'], ['id' => 3]))->toBody());
        $this->assertError(
            static fn() => (new TagWrite(additional: ['parent' => 4]))->toBody(),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => (new TagWrite(name: 'News', additional: ['name' => 'Other']))->toBody(),
            'wordpresssdk.request.invalid',
        );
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

    private static function record(int $status, int $id): Response
    {
        return new Response($status, [], '{"id":' . $id . ',"taxonomy":"post_tag"}');
    }
}
