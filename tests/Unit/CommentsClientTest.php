<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\CommentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CommentsClientTest extends TestCase
{
    public function testSevenOperationsAndTypedPagingUseStockRoutes(): void
    {
        $http = new QueueClient([
            self::record(201, 5),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5}]'),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5}]'),
            self::record(200, 5), self::record(200, 5), self::record(200, 5), self::record(200, 5),
            new Response(200, [], '{"id":5,"status":"trash"}'),
            new Response(200, [], '{"deleted":true,"previous":{"id":5}}'),
        ]);
        $comments = (new SiteClient(new SiteConfig('https://example.test'), $http))->comments();
        self::assertSame(5, $comments->create(new CommentWrite(content: '<b>Hello</b>', post: 2))->id);
        self::assertSame('POST', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/comments', $http->requests[0]->getUri()->getPath());
        self::assertSame('{"content":"<b>Hello</b>","post":2}', (string) $http->requests[0]->getBody());
        self::assertSame(2, $comments->list(['page' => '2', '_fields' => 'content'])->number);
        self::assertSame('page=2&_fields=content%2Cid', $http->requests[1]->getUri()->getQuery());
        self::assertSame(5, $comments->page(['_fields' => ['content']], 1)->items[0]->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[2]->getUri()->getQuery());
        self::assertSame(5, $comments->get(5, 'edit', 'secret', 'content')->id);
        self::assertSame('context=edit&password=secret&_fields=content%2Cid', $http->requests[3]->getUri()->getQuery());
        self::assertSame(5, $comments->update(5, new CommentWrite(status: 'hold'))->id);
        self::assertSame(5, $comments->replace(5, new CommentWrite(content: 'New'))->id);
        self::assertSame(5, $comments->patch(5, new CommentWrite(content: 'Patch'))->id);
        self::assertSame(['POST', 'PUT', 'PATCH'], array_map(
            static fn($request): string => $request->getMethod(),
            array_slice($http->requests, 4, 3),
        ));
        $trashed = $comments->delete(5);
        self::assertFalse($trashed->permanent);
        self::assertSame('trash', $trashed->record->status);
        self::assertSame('', $http->requests[7]->getUri()->getQuery());
        $deleted = $comments->delete(5, force: true, password: 'secret');
        self::assertTrue($deleted->permanent);
        self::assertSame(5, $deleted->record->id);
        self::assertSame('force=1&password=secret', $http->requests[8]->getUri()->getQuery());
    }

    public function testProjectionAndMatchingBodyId(): void
    {
        $http = new QueueClient([self::record(200, 7), self::record(200, 7), self::record(200, 7)]);
        $comments = (new SiteClient(new SiteConfig('https://example.test'), $http))->comments();
        self::assertSame(7, $comments->get(7, fields: ['content'])->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[0]->getUri()->getQuery());
        self::assertSame(7, $comments->update(7, new CommentWrite(additional: ['id' => 7]))->id);
        self::assertSame(7, $comments->get(7, fields: 'id,content')->id);
        self::assertSame('context=view&_fields=id%2Ccontent', $http->requests[2]->getUri()->getQuery());
    }

    public function testInvalidIdsPagesConflictsAndResponsesFailBeforeSideEffects(): void
    {
        $http = new RecordingClient(self::record(200, 5));
        $comments = (new SiteClient(new SiteConfig('https://example.test'), $http))->comments();
        $this->assertSdkError(static fn() => $comments->get(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(static fn() => $comments->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertSdkError(static fn() => $comments->list(['page' => 'bad']), 'wordpresssdk.pagination.invalid');
        foreach (['update', 'replace', 'patch'] as $method) {
            $this->assertSdkError(
                static fn() => $comments->{$method}(5, new CommentWrite(additional: ['id' => 6])),
                'wordpresssdk.request.invalid',
            );
        }
        self::assertNull($http->request);
        $http = new RecordingClient(new Response(200, [], 'true'));
        $comments = (new SiteClient(new SiteConfig('https://example.test'), $http))->comments();
        $this->assertSdkError(static fn() => $comments->get(1), 'wordpresssdk.response.invalid');
        $this->assertSdkError(static fn() => $comments->delete(1), 'wordpresssdk.response.invalid');
    }

    public function testUnavailableRouteUsesSharedErrorCategory(): void
    {
        $http = new RecordingClient(new Response(404, [], '{"code":"rest_no_route","message":"Not found"}'));
        $comments = (new SiteClient(new SiteConfig('https://example.test'), $http))->comments();
        $this->assertSdkError(static fn() => $comments->list(), 'wordpresssdk.route.unavailable');
    }

    /** @param callable(): mixed $action */
    private function assertSdkError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }

    private static function record(int $status, int $id): Response
    {
        return new Response($status, [], '{"id":' . $id . ',"type":"comment"}');
    }
}
