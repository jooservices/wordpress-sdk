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

final class ApplicationPasswordCreateClientTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testCreateUsesSelfAndNumericUserRoutesWithOnlyAdvertisedFields(): void
    {
        $row = '{"uuid":"' . self::UUID . '","name":"Consumer","password":"one-time-value"}';
        $http = new QueueClient([
            new Response(201, [], $row),
            new Response(201, [], $row),
            new Response(201, [], $row),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $self = $site->applicationPasswords()->create('Consumer');
        self::assertSame('one-time-value', $self->revealPassword());
        $numeric = $site->applicationPasswords(7)->create('Consumer', self::UUID);
        self::assertSame(self::UUID, $numeric->metadata->uuid);
        $site->applicationPasswords()->create('Consumer', '');
        self::assertSame(
            ['POST', 'POST', 'POST'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests)
        );
        self::assertSame([
            '/wp-json/wp/v2/users/me/application-passwords',
            '/wp-json/wp/v2/users/7/application-passwords',
            '/wp-json/wp/v2/users/me/application-passwords',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame(['name' => 'Consumer'], json_decode((string) $http->requests[0]->getBody(), true));
        self::assertSame(
            ['name' => 'Consumer', 'app_id' => self::UUID],
            json_decode((string) $http->requests[1]->getBody(), true)
        );
        self::assertSame(
            ['name' => 'Consumer', 'app_id' => ''],
            json_decode((string) $http->requests[2]->getBody(), true)
        );
    }

    public function testInvalidInputNeverReachesTransport(): void
    {
        $http = new RecordingClient(new Response(201, [], '{}'));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        foreach (['', ' ', "\t\n"] as $name) {
            $this->assertError(static fn() => $client->create($name), 'wordpresssdk.request.invalid');
        }
        foreach (['invalid', 'abc/../secret'] as $appId) {
            $this->assertError(static fn() => $client->create('Consumer', $appId), 'wordpresssdk.request.invalid');
        }
        self::assertNull($http->request);
    }

    public function testPermissionValidationAndUnavailableRouteErrorsAreStable(): void
    {
        $http = new QueueClient([
            new Response(400, [], '{"code":"rest_invalid_param","message":"private-response-marker"}'),
            new Response(403, [], '{"code":"rest_cannot_create_application_passwords"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        $this->assertError(static fn() => $client->create('Consumer'), 'wordpresssdk.validation.failed');
        $this->assertError(static fn() => $client->create('Consumer'), 'wordpresssdk.auth.forbidden');
        $this->assertError(static fn() => $client->create('Consumer'), 'wordpresssdk.route.unavailable');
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
