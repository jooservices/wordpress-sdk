<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\PluginRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PluginsClientTest extends TestCase
{
    public function testCollectionAndItemKeepSchemaFieldsAndIdentifiers(): void
    {
        $data = [
            'plugin' => 'classic-editor/classic-editor', 'name' => 'Classic Editor',
            'status' => 'active', 'version' => '1.6.7', 'author' => 'Contributors',
            'author_uri' => 'https://example.test/author', 'plugin_uri' => 'https://example.test/plugin',
            'textdomain' => 'classic-editor', 'requires_wp' => '6.0', 'requires_php' => '7.4',
            'network_only' => false, 'description' => ['raw' => 'Raw', 'rendered' => '<p>Raw</p>'],
            'extension' => ['key' => 1],
        ];
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $http = new QueueClient([
            new Response(200, [], '[' . $json . ']'),
            new Response(200, [], $json),
        ]);
        $client = new SiteClient(new SiteConfig('https://example.test'), $http);
        $list = $client->plugins()->list(['context' => 'edit', 'search' => 'classic', 'status' => ['active']]);
        self::assertCount(1, $list);
        $record = $list[0];
        self::assertInstanceOf(PluginRecord::class, $record);
        self::assertSame('classic-editor/classic-editor', $record->plugin);
        self::assertSame('Classic Editor', $record->name);
        self::assertSame('active', $record->status);
        self::assertSame('1.6.7', $record->version);
        self::assertSame('Contributors', $record->author);
        self::assertSame('https://example.test/author', $record->authorUri);
        self::assertSame('https://example.test/plugin', $record->pluginUri);
        self::assertSame('classic-editor', $record->textdomain);
        self::assertSame('6.0', $record->requiresWp);
        self::assertSame('7.4', $record->requiresPhp);
        self::assertFalse($record->networkOnly);
        self::assertSame('Raw', $record->description?->raw);
        self::assertSame('<p>Raw</p>', $record->description->rendered);
        self::assertSame(['key' => 1], $record->additional['extension']);
        self::assertSame('/wp-json/wp/v2/plugins', $http->requests[0]->getUri()->getPath());
        self::assertSame('context=edit&search=classic&status%5B0%5D=active', $http->requests[0]->getUri()->getQuery());
        self::assertSame($record->plugin, $client->plugins()->get($record->plugin, 'embed')->plugin);
        self::assertSame(
            '/wp-json/wp/v2/plugins/classic-editor/classic-editor',
            $http->requests[1]->getUri()->getPath(),
        );
        self::assertSame('context=embed', $http->requests[1]->getUri()->getQuery());
    }

    public function testSparseProjectionAndBadRecords(): void
    {
        $record = PluginRecord::fromWordPress(['plugin' => 'hello']);
        self::assertNull($record->name);
        self::assertNull($record->description);
        self::assertNull($record->networkOnly);
        self::assertSame([], $record->additional);
        foreach (
            [[], ['plugin' => 4], ['plugin' => ''], ['plugin' => 'hello', 'status' => 'network-active'],
            ['plugin' => 'hello', 'description' => 'bad'], ['plugin' => 'hello', 'description' => []],
            ['plugin' => 'hello', 'name' => false], ['plugin' => 'hello', 'network_only' => 1],
            ['plugin' => 'hello', 'description' => ['raw' => false]], [0 => 'bad', 'plugin' => 'hello'],
            ] as $bad
        ) {
            $this->assertError(static fn() => PluginRecord::fromWordPress($bad), 'wordpresssdk.response.invalid');
        }
    }

    public function testCollectionShapeIdentifierAndHttpFailures(): void
    {
        foreach (['{"bad":1}', 'null', '[false]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->plugins()->list(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (['[]', '{}', 'null'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->plugins()->get('hello'),
                'wordpresssdk.response.invalid',
            );
        }
        $client = new SiteClient(
            new SiteConfig('https://example.test'),
            new RecordingClient(new Response(200, [], '{}')),
        );
        foreach (['', 'bad.php', '../bad', '/bad', 'bad/', 'foo/bar/baz', 'foo?bar'] as $bad) {
            $this->assertError(static fn() => $client->plugins()->get($bad), 'wordpresssdk.request.invalid');
        }
        foreach (
            [401 => 'wordpresssdk.auth.unauthorized', 403 => 'wordpresssdk.auth.forbidden',
            404 => 'wordpresssdk.resource.missing'] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_plugin_not_found","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->plugins()->get('hello'),
                $code,
            );
        }
        $http = new RecordingClient(new Response(200, [], '[]'));
        self::assertSame([], (new SiteClient(new SiteConfig('https://example.test'), $http))->plugins()->list());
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
