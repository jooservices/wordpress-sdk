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

final class ApplicationPasswordsClientTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testSelfAndNumericUserReadRoutesAreTyped(): void
    {
        $row = '{"uuid":"' . self::UUID . '","name":"Consumer"}';
        $http = new QueueClient([
            new Response(200, [], '[' . $row . ']'),
            new Response(200, [], $row),
            new Response(200, [], $row),
            new Response(200, [], '[' . $row . ']'),
            new Response(200, [], $row),
            new Response(200, [], $row),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $self = $site->applicationPasswords();
        self::assertSame(self::UUID, $self->list('edit')->items[0]->uuid);
        self::assertSame('Consumer', $self->get(self::UUID)->name);
        self::assertSame(self::UUID, $self->introspect()->uuid);
        $other = $site->applicationPasswords(7);
        self::assertSame(self::UUID, $other->list()->items[0]->uuid);
        self::assertSame(self::UUID, $other->get(self::UUID)->uuid);
        self::assertSame(self::UUID, $other->introspect()->uuid);
        self::assertSame([
            '/wp-json/wp/v2/users/me/application-passwords',
            '/wp-json/wp/v2/users/me/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/me/application-passwords/introspect',
            '/wp-json/wp/v2/users/7/application-passwords',
            '/wp-json/wp/v2/users/7/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/7/application-passwords/introspect',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('context=edit', $http->requests[0]->getUri()->getQuery());
        self::assertSame('context=view', $http->requests[1]->getUri()->getQuery());
    }

    public function testInvalidUserUuidAndMalformedResponsesFailPredictably(): void
    {
        $http = new RecordingClient(new Response(200, [], 'true'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        foreach ([0, -1, 'admin', '5'] as $user) {
            $this->assertError(static fn() => $site->applicationPasswords($user), 'wordpresssdk.request.invalid');
        }
        $client = $site->applicationPasswords();
        $this->assertError(static fn() => $client->get('../secret'), 'wordpresssdk.request.invalid');
        self::assertNull($http->request);
        $this->assertError(static fn() => $client->list(), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $client->get(self::UUID), 'wordpresssdk.response.invalid');
        $this->assertError(static fn() => $client->introspect(), 'wordpresssdk.response.invalid');
    }

    public function testPermissionMissingAndUnavailableRoutesUseSharedCategories(): void
    {
        $http = new QueueClient([
            new Response(401, [], '{"code":"rest_not_logged_in","message":"private-response-marker"}'),
            new Response(403, [], '{"code":"rest_cannot_list_application_passwords"}'),
            new Response(404, [], '{"code":"rest_application_password_not_found"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $client = $site->applicationPasswords();
        $this->assertError(static fn() => $client->list(), 'wordpresssdk.auth.unauthorized');
        $this->assertError(static fn() => $client->list(), 'wordpresssdk.auth.forbidden');
        $this->assertError(static fn() => $client->get(self::UUID), 'wordpresssdk.resource.missing');
        $this->assertError(static fn() => $client->introspect(), 'wordpresssdk.route.unavailable');
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected Application Password SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('private-response-marker', $error->getMessage());
        }
    }
}
