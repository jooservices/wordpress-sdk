<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\UserWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class UsersClientTest extends TestCase
{
    public function testAllNineWriteOperationsUseTypedRoutesAndDeleteReassignment(): void
    {
        $http = new QueueClient([
            new Response(201, [], '{"id":9,"username":"writer"}'),
            ...array_fill(0, 6, new Response(200, [], '{"id":9,"name":"Changed"}')),
            new Response(200, [], '{"deleted":true,"previous":{"id":9}}'),
            new Response(200, [], '{"deleted":true,"previous":{"id":9}}'),
        ]);
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        self::assertSame(9, $users->create(new UserWrite('writer', 'writer@example.test', 'secret-canary'))->id);
        self::assertSame(9, $users->update(9, new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->replace(9, new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->patch(9, new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->updateMe(new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->replaceMe(new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->patchMe(new UserWrite(name: 'Changed'))->id);
        self::assertSame(9, $users->delete(9, 1)->record->id);
        self::assertSame(9, $users->deleteMe(1)->record->id);
        self::assertSame(
            ['POST', 'POST', 'PUT', 'PATCH', 'POST', 'PUT', 'PATCH', 'DELETE', 'DELETE'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests),
        );
        self::assertSame(
            ['/wp-json/wp/v2/users', '/wp-json/wp/v2/users/9', '/wp-json/wp/v2/users/9',
                '/wp-json/wp/v2/users/9', '/wp-json/wp/v2/users/me', '/wp-json/wp/v2/users/me',
                '/wp-json/wp/v2/users/me', '/wp-json/wp/v2/users/9', '/wp-json/wp/v2/users/me'],
            array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests),
        );
        self::assertSame('force=1&reassign=1', $http->requests[7]->getUri()->getQuery());
        self::assertSame('force=1&reassign=1', $http->requests[8]->getUri()->getQuery());
    }

    public function testWriteValidationAndMalformedDeletionFailPredictably(): void
    {
        $http = new RecordingClient(new Response(200, [], 'true'));
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        foreach (
            [
            static fn() => $users->create(new UserWrite()),
            static fn() => $users->create(new UserWrite('writer')),
            static fn() => $users->create(new UserWrite('writer', 'writer@example.test')),
            static fn() => $users->update(0, new UserWrite(name: 'Changed')),
            static fn() => $users->replace(0, new UserWrite(name: 'Changed')),
            static fn() => $users->patch(0, new UserWrite(name: 'Changed')),
            static fn() => $users->delete(0, 1),
            static fn() => $users->delete(1, 0),
            static fn() => $users->deleteMe(0),
            ] as $action
        ) {
            $this->assertError($action, 'wordpresssdk.request.invalid');
        }
        self::assertNull($http->request);
        $this->assertError(static fn() => $users->delete(1, 2), 'wordpresssdk.response.invalid');
    }

    public function testRejectedWritesRedactPasswordFromCapturedTraceArguments(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        $canary = bin2hex(random_bytes(16));
        $http = new QueueClient(array_fill(0, 7, new Response(403, [], '{"code":"rest_forbidden"}')));
        $users = (new SiteClient(new SiteConfig('https://example.test'), $http))->users();
        $write = new UserWrite(password: $canary);
        $actions = [
            static fn() => $users->create(new UserWrite('writer', 'writer@example.test', $canary)),
            static fn() => $users->update(5, $write),
            static fn() => $users->replace(5, $write),
            static fn() => $users->patch(5, $write),
            static fn() => $users->updateMe($write),
            static fn() => $users->replaceMe($write),
            static fn() => $users->patchMe($write),
        ];
        try {
            foreach ($actions as $action) {
                try {
                    $action();
                    self::fail('Expected rejected user write.');
                } catch (WordPressSdkException $error) {
                    self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
                    $arguments = array_map(static fn(array $frame): array => $frame['args'] ?? [], $error->getTrace());
                    self::assertStringNotContainsString($canary, var_export($arguments, true));
                    self::assertStringNotContainsString($canary, var_export($error->getTrace(), true));
                }
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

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
