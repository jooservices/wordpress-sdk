<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\PluginInstall;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PluginInstallTest extends TestCase
{
    public function testInstallSendsOnlyAdvertisedArgumentsAndReturnsTypedMetadata(): void
    {
        $http = new QueueClient([new Response(201, [], json_encode([
            'plugin' => 'classic-editor/classic-editor',
            'name' => 'Classic Editor',
            'version' => '1.6.7',
            'status' => 'active',
        ], JSON_THROW_ON_ERROR))]);
        $record = (new SiteClient(new SiteConfig('https://example.test'), $http))
            ->plugins()->install(new PluginInstall('classic-editor', 'active'));
        self::assertSame('classic-editor/classic-editor', $record->plugin);
        self::assertSame('1.6.7', $record->version);
        self::assertSame('active', $record->status);
        self::assertSame('POST', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/plugins', $http->requests[0]->getUri()->getPath());
        self::assertSame(
            ['slug' => 'classic-editor', 'status' => 'active'],
            json_decode((string) $http->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR),
        );
        self::assertSame(
            ['slug' => 'classic-editor', 'status' => 'inactive'],
            (new PluginInstall('classic-editor'))->toBody(),
        );
    }

    public function testInvalidRequestsAndResponses(): void
    {
        foreach (['', 'bad/slug', 'bad.php', 'UPPER', 'bad space'] as $bad) {
            $this->assertError(static fn() => new PluginInstall($bad), 'wordpresssdk.request.invalid');
        }
        $this->assertError(
            static fn() => new PluginInstall('classic-editor', 'network-active'),
            'wordpresssdk.request.invalid',
        );
        foreach (['null', '[]', '{}', '[{"plugin":"bad"}]'] as $body) {
            $http = new RecordingClient(new Response(201, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->install(new PluginInstall('classic-editor')),
                'wordpresssdk.response.invalid',
            );
        }
    }

    public function testMissingPackageAndDeniedRolesHaveStableErrors(): void
    {
        foreach (
            [
            401 => 'wordpresssdk.auth.unauthorized',
            403 => 'wordpresssdk.auth.forbidden',
            404 => 'wordpresssdk.resource.missing',
            500 => 'wordpresssdk.server.failed',
            ] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"plugins_api_failed","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->install(new PluginInstall('classic-editor')),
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
