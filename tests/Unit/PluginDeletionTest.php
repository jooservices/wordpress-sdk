<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\PluginDeletion;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PluginDeletionTest extends TestCase
{
    public function testDeleteReturnsTypedPreviousRecordAndUsesItemRoute(): void
    {
        $http = new RecordingClient(new Response(200, [], json_encode([
            'deleted' => true,
            'previous' => [
                'plugin' => 'classic-editor/classic-editor',
                'status' => 'inactive',
                'version' => '1.6.7',
            ],
            'future' => ['key' => 1],
        ], JSON_THROW_ON_ERROR)));
        $result = (new SiteClient(new SiteConfig('https://example.test'), $http))
            ->plugins()->delete('classic-editor/classic-editor', 'edit');
        self::assertInstanceOf(PluginDeletion::class, $result);
        self::assertTrue($result->deleted);
        self::assertSame('classic-editor/classic-editor', $result->previous->plugin);
        self::assertSame('inactive', $result->previous->status);
        self::assertSame('1.6.7', $result->previous->version);
        self::assertSame(['future' => ['key' => 1]], $result->additional);
        self::assertNotNull($http->request);
        self::assertSame('DELETE', $http->request->getMethod());
        self::assertSame('/wp-json/wp/v2/plugins/classic-editor/classic-editor', $http->request->getUri()->getPath());
        self::assertSame('context=edit', $http->request->getUri()->getQuery());
    }

    public function testInvalidResponseAndIdentifierAreRejected(): void
    {
        foreach (
            [
                [], ['deleted' => false, 'previous' => ['plugin' => 'hello']],
                ['deleted' => true], ['deleted' => true, 'previous' => []],
                ['deleted' => true, 'previous' => ['hello']],
                ['deleted' => true, 'previous' => ['plugin' => 7]],
            ] as $bad
        ) {
            $this->assertError(static fn() => PluginDeletion::fromWordPress($bad), 'wordpresssdk.response.invalid');
        }
        foreach (['[]', 'null', '{}', '{"deleted":true,"previous":{"plugin":"wrong"}}'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->delete('hello'),
                'wordpresssdk.response.invalid',
            );
        }
        $client = new SiteClient(
            new SiteConfig('https://example.test'),
            new RecordingClient(new Response(200, [], '{}')),
        );
        $this->assertError(static fn() => $client->plugins()->delete('../hello'), 'wordpresssdk.request.invalid');
    }

    public function testWordPressFailuresKeepStableSdkCategories(): void
    {
        foreach (
            [
                400 => 'wordpresssdk.validation.failed',
                401 => 'wordpresssdk.auth.unauthorized',
                403 => 'wordpresssdk.auth.forbidden',
                404 => 'wordpresssdk.resource.missing',
            ] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_cannot_delete_active_plugin","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->plugins()->delete('hello'),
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
