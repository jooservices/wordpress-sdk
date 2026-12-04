<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class UsersClientTest extends TestCase
{
    public function testCollectionItemAndCurrentUserHaveTypedResponsesAndCorrectRoutes(): void
    {
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], '[{"id":5,"name":"Writer"}]'),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5,"slug":"writer"}]'),
            new Response(200, [], '{"id":5,"name":"Writer"}'),
            new Response(200, [], '{"id":5,"username":"writer","roles":["author"]}'),
        ]);
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        self::assertSame('Writer', $users->list(['search' => 'Writer', '_fields' => 'name'])->items[0]->name);
        self::assertSame('writer', $users->page(['_fields' => ['slug']], 1)->items[0]->slug);
        self::assertSame(5, $users->get(5, 'edit', 'name')->id);
        self::assertSame(['author'], $users->me('edit', ['roles'])->roles);
        self::assertSame([
            '/wp-json/wp/v2/users', '/wp-json/wp/v2/users', '/wp-json/wp/v2/users/5',
            '/wp-json/wp/v2/users/me',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('search=Writer&_fields=name%2Cid', $http->requests[0]->getUri()->getQuery());
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[1]->getUri()->getQuery());
        self::assertSame('context=edit&_fields=name%2Cid', $http->requests[2]->getUri()->getQuery());
        self::assertSame(
            'context=edit&_fields%5B0%5D=roles&_fields%5B1%5D=id',
            $http->requests[3]->getUri()->getQuery(),
        );
    }

    public function testOffsetAndPageFiltersPreserveNavigationContracts(): void
    {
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '2', 'X-WP-TotalPages' => '1'], '[{"id":5}]'),
            new Response(200, ['X-WP-Total' => '2', 'X-WP-TotalPages' => '2'], '[{"id":6}]'),
        ]);
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        $offset = $users->list(['offset' => 1]);
        self::assertSame(5, $offset->items[0]->id);
        self::assertNull($offset->nextPage);
        self::assertNull($offset->previousPage);
        self::assertSame('offset=1', $http->requests[0]->getUri()->getQuery());
        $page = $users->list(['page' => '2']);
        self::assertSame(2, $page->number);
        self::assertSame(6, $page->items[0]->id);
    }

    public function testInvalidIdsPagesAndPayloadsFailPredictably(): void
    {
        $http = new RecordingClient(new Response(200, [], 'true'));
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        $this->assertError(static fn() => $users->get(0), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => $users->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertError(static fn() => $users->list(['page' => 'bad']), 'wordpresssdk.pagination.invalid');
        $this->assertError(static fn() => $users->page(number: 0), 'wordpresssdk.pagination.invalid');
        self::assertNull($http->request);
        $this->assertError(static fn() => $users->get(1), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $users->me(), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $users->list(), 'wordpresssdk.pagination.invalid');
    }

    public function testPermissionAndUnavailableResponsesUseSharedErrorMapping(): void
    {
        $http = new QueueClient([
            new Response(401, [], '{"code":"rest_not_logged_in","message":"secret-canary"}'),
            new Response(403, [], '{"code":"rest_forbidden_context"}'),
            new Response(404, [], '{"code":"rest_user_invalid_id"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
        ]);
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        $this->assertError(static fn() => $users->me(), 'wordpresssdk.auth.unauthorized');
        $this->assertError(static fn() => $users->list(['context' => 'edit']), 'wordpresssdk.auth.forbidden');
        $this->assertError(static fn() => $users->get(999), 'wordpresssdk.resource.missing');
        $this->assertError(static fn() => $users->list(), 'wordpresssdk.route.unavailable');
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('secret-canary', $error->getMessage());
        }
    }
}
