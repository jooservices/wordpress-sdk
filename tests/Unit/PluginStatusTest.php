<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\PluginStatusWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PluginStatusTest extends TestCase
{
    public function testAllAliasesSendStatusAndReturnTypedFinalState(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"plugin":"hello","status":"active","name":"Hello Dolly"}'),
            new Response(200, [], '{"plugin":"hello","status":"inactive","name":"Hello Dolly"}'),
            new Response(200, [], '{"plugin":"hello","status":"active","name":"Hello Dolly"}'),
        ]);
        $plugins = (new SiteClient(new SiteConfig('https://example.test'), $http))->plugins();
        self::assertSame('active', $plugins->update('hello', new PluginStatusWrite('active'))->status);
        self::assertSame('inactive', $plugins->replace('hello', new PluginStatusWrite('inactive'))->status);
        self::assertSame('active', $plugins->patch('hello', new PluginStatusWrite('active'), 'edit')->status);
        foreach (['POST', 'PUT', 'PATCH'] as $index => $method) {
            $request = $http->requests[$index];
            self::assertSame($method, $request->getMethod());
            self::assertSame('/wp-json/wp/v2/plugins/hello', $request->getUri()->getPath());
            self::assertSame($index === 2 ? 'context=edit' : 'context=view', $request->getUri()->getQuery());
            self::assertSame(
                ['status' => $index === 1 ? 'inactive' : 'active'],
                json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR),
            );
        }
    }

    public function testInvalidStatusRouteResponseAndPermissions(): void
    {
        foreach (['', 'network-active', 'enabled'] as $status) {
            $this->assertError(static fn() => new PluginStatusWrite($status), 'wordpresssdk.request.invalid');
        }
        self::assertSame(['status' => 'active'], (new PluginStatusWrite('active'))->toBody());
        $client = new SiteClient(
            new SiteConfig('https://example.test'),
            new RecordingClient(new Response(200, [], '{}')),
        );
        $this->assertError(
            static fn() => $client->plugins()->update('bad/too/many', new PluginStatusWrite('active')),
            'wordpresssdk.request.invalid',
        );
        foreach (['null', '[]', '{}', '[{"plugin":"hello"}]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->patch('hello', new PluginStatusWrite('active')),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (
            [401 => 'wordpresssdk.auth.unauthorized', 403 => 'wordpresssdk.auth.forbidden',
            404 => 'wordpresssdk.resource.missing', 400 => 'wordpresssdk.validation.failed'] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_plugin_not_found","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->update('hello', new PluginStatusWrite('active')),
                $code,
            );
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
            self::assertStringNotContainsString('private-canary', $error->getMessage());
        }
    }
}
