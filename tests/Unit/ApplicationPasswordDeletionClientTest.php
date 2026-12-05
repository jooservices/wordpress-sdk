<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordBulkDeletion;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordDeletion;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ApplicationPasswordDeletionClientTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testSingleAndBulkDeleteUseBothUserPathsAndTypedResponses(): void
    {
        $single = '{"deleted":true,"previous":{"uuid":"' . self::UUID . '","name":"Old"}}';
        $bulk = '{"deleted":true,"count":2}';
        $http = new QueueClient([
            new Response(200, [], $single), new Response(200, [], $bulk),
            new Response(200, [], $single), new Response(200, [], $bulk),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        foreach ([$site->applicationPasswords(), $site->applicationPasswords(7)] as $client) {
            $deleted = $client->delete(self::UUID);
            self::assertTrue($deleted->deleted);
            self::assertSame('Old', $deleted->previous->name);
            $all = $client->deleteAll();
            self::assertTrue($all->deleted);
            self::assertSame(2, $all->count);
        }
        self::assertSame(['DELETE', 'DELETE', 'DELETE', 'DELETE'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests
        ));
        self::assertSame([
            '/wp-json/wp/v2/users/me/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/me/application-passwords',
            '/wp-json/wp/v2/users/7/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/7/application-passwords',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
    }

    public function testInvalidUuidFailsBeforeTransport(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        $this->assertError(static fn() => $client->delete('../bad'), 'wordpresssdk.request.invalid');
        self::assertNull($http->request);
    }

    public function testStableErrorsAndInvalidResponses(): void
    {
        $secret = bin2hex(random_bytes(24));
        $http = new QueueClient([
            new Response(401, [], '{"code":"rest_not_logged_in"}'),
            new Response(403, [], '{"code":"rest_cannot_delete_application_password"}'),
            new Response(404, [], '{"code":"rest_application_password_not_found"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
            new Response(200, [], '{"deleted":true,"previous":{"uuid":"' . self::UUID
                . '","name":"Old","password":"' . $secret . '"}}'),
            new Response(200, [], '{"deleted":true,"count":-1}'),
            new Response(200, [], '[]'),
            new Response(200, [], 'null'),
            new Response(200, [], '[1]'),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        $this->assertError(static fn() => $client->delete(self::UUID), 'wordpresssdk.auth.unauthorized');
        $this->assertError(static fn() => $client->deleteAll(), 'wordpresssdk.auth.forbidden');
        $this->assertError(static fn() => $client->delete(self::UUID), 'wordpresssdk.resource.missing');
        $this->assertError(static fn() => $client->deleteAll(), 'wordpresssdk.route.unavailable');
        $this->assertError(static fn() => $client->delete(self::UUID), 'wordpresssdk.response.invalid', $secret);
        $this->assertError(static fn() => $client->deleteAll(), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $client->deleteAll(), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $client->delete(self::UUID), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $client->deleteAll(), 'wordpresssdk.response.invalid');
        foreach (
            [
                static fn() => ApplicationPasswordDeletion::fromWordPress(['deleted' => false]),
                static fn() => ApplicationPasswordBulkDeletion::fromWordPress(['deleted' => true, 'count' => '2']),
            ] as $action
        ) {
            $this->assertError($action, 'wordpresssdk.response.invalid');
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code, string $secret = ''): void
    {
        try {
            $action();
            self::fail('Expected Application Password SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            if ($secret !== '') {
                self::assertStringNotContainsString($secret, $error->getMessage());
                $sdkFrames = array_values(array_filter(
                    $error->getTrace(),
                    static fn(array $frame): bool => str_contains((string) ($frame['file'] ?? ''), '/src/')
                ));
                self::assertNotEmpty($sdkFrames);
                self::assertStringNotContainsString($secret, var_export($sdkFrames, true));
            }
        }
    }
}
