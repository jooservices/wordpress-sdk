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

final class ApplicationPasswordUpdateClientTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testThreeAliasesSupportSelfAndNumericUserWithTypedMetadata(): void
    {
        $row = '{"uuid":"' . self::UUID . '","name":"Renamed","app_id":"' . self::UUID . '"}';
        $http = new QueueClient(array_fill(0, 6, new Response(200, [], $row)));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        foreach ([$site->applicationPasswords(), $site->applicationPasswords(7)] as $client) {
            self::assertSame('Renamed', $client->update(self::UUID, name: 'Renamed')->name);
            self::assertSame(self::UUID, $client->replace(self::UUID, name: 'Renamed')->appId);
            self::assertSame(self::UUID, $client->patch(self::UUID, name: 'Renamed')->uuid);
        }
        self::assertSame(
            ['POST', 'PUT', 'PATCH', 'POST', 'PUT', 'PATCH'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests)
        );
        self::assertSame([
            '/wp-json/wp/v2/users/me/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/me/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/me/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/7/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/7/application-passwords/' . self::UUID,
            '/wp-json/wp/v2/users/7/application-passwords/' . self::UUID,
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame(['name' => 'Renamed'], json_decode((string) $http->requests[0]->getBody(), true));
        self::assertSame(['name' => 'Renamed'], json_decode((string) $http->requests[1]->getBody(), true));
        self::assertSame(['name' => 'Renamed'], json_decode((string) $http->requests[2]->getBody(), true));
    }

    public function testInvalidUuidAndFieldsFailBeforeTransport(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        foreach (['update', 'replace', 'patch'] as $method) {
            $this->assertError(
                static fn() => $client->$method('../bad', name: 'Renamed'),
                'wordpresssdk.request.invalid'
            );
            $this->assertError(
                static fn() => $client->$method(self::UUID, name: " \t"),
                'wordpresssdk.request.invalid'
            );
        }
        self::assertNull($http->request);
    }

    public function testErrorsAndSecretBearingResponsesAreSafe(): void
    {
        $secret = bin2hex(random_bytes(24));
        $http = new QueueClient([
            new Response(400, [], '{"code":"rest_invalid_param","message":"private-response-marker"}'),
            new Response(403, [], '{"code":"rest_cannot_edit_application_password"}'),
            new Response(404, [], '{"code":"rest_application_password_not_found"}'),
            new Response(404, [], '{"code":"rest_no_route"}'),
            new Response(200, [], '{"uuid":"' . self::UUID . '","name":"Changed","password":"' . $secret . '"}'),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->applicationPasswords();
        $this->assertError(
            static fn() => $client->update(self::UUID, name: 'Changed'),
            'wordpresssdk.validation.failed'
        );
        $this->assertError(
            static fn() => $client->replace(self::UUID, name: 'Changed'),
            'wordpresssdk.auth.forbidden'
        );
        $this->assertError(
            static fn() => $client->patch(self::UUID, name: 'Changed'),
            'wordpresssdk.resource.missing'
        );
        $this->assertError(
            static fn() => $client->update(self::UUID, name: 'Changed'),
            'wordpresssdk.route.unavailable'
        );
        $this->assertError(
            static fn() => $client->update(self::UUID, name: 'Changed'),
            'wordpresssdk.response.invalid',
            $secret
        );
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code, string $secret = ''): void
    {
        try {
            $action();
            self::fail('Expected Application Password SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('private-response-marker', $error->getMessage());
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
