<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ThemeStyleRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ThemeStylesClientTest extends TestCase
{
    public function testThemeAndVariationsPreserveDataAndRoutes(): void
    {
        $theme = [
            'settings' => ['color' => ['palette' => [['slug' => 'blue']]]],
            'styles' => ['blocks' => []], '_links' => ['self' => []],
        ];
        $variation = [
            'version' => 3, 'title' => 'Evening', 'settings' => [],
            'styles' => ['color' => ['background' => '#111']],
        ];
        $http = new QueueClient([
            new Response(200, [], json_encode($theme, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([$variation], JSON_THROW_ON_ERROR)),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->themeStyles();
        $record = $client->get('vendor/child', ['_fields' => 'settings,styles,_links']);
        self::assertInstanceOf(ThemeStyleRecord::class, $record);
        self::assertSame($theme, $record->data);
        self::assertSame($theme['settings'], $record->settings);
        self::assertNull($record->title);
        self::assertNull($record->version);
        $variations = $client->variations('vendor/child', ['_fields' => 'settings,styles,title,version']);
        self::assertCount(1, $variations);
        self::assertSame($variation, $variations[0]->data);
        self::assertSame('Evening', $variations[0]->title);
        self::assertSame(3, $variations[0]->version);
        self::assertSame('/wp-json/wp/v2/global-styles/themes/vendor/child', $http->requests[0]->getUri()->getPath());
        self::assertSame('_fields=settings%2Cstyles%2C_links', $http->requests[0]->getUri()->getQuery());
        self::assertSame(
            '/wp-json/wp/v2/global-styles/themes/vendor/child/variations',
            $http->requests[1]->getUri()->getPath(),
        );
        self::assertSame(
            '_fields=settings%2Cstyles%2Ctitle%2Cversion',
            $http->requests[1]->getUri()->getQuery(),
        );
    }

    public function testEmptyVariationsAndInvalidStylesheets(): void
    {
        $http = new QueueClient([new Response(200, [], '[]')]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->themeStyles();
        self::assertSame([], $client->variations('twentytwentyfive'));
        foreach (['', '../secret', 'vendor/../secret', 'vendor/a/b', 'bad?query', '.', '..'] as $stylesheet) {
            $recording = new RecordingClient(new Response(200, [], '{}'));
            $subject = (new SiteClient(new SiteConfig('https://example.test'), $recording))->themeStyles();
            $actions = [
                static fn() => $subject->get($stylesheet),
                static fn() => $subject->variations($stylesheet),
            ];
            foreach ($actions as $action) {
                self::assertError($action, 'wordpresssdk.request.invalid');
            }
            self::assertNull($recording->request);
        }
    }

    public function testMalformedPayloadsAreRejected(): void
    {
        foreach (['[]', '{}', '{"settings":[],"styles":"bad"}', '{"settings":{},"styles":{}}'] as $body) {
            $http = new QueueClient([new Response(200, [], $body)]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->themeStyles();
            if ($body === '{"settings":{},"styles":{}}') {
                self::assertSame([], $client->get('theme')->settings);
            } else {
                self::assertError(static fn() => $client->get('theme'), 'wordpresssdk.response.invalid');
            }
        }
        foreach (['null', '[null]', '[[]]', '[{}]'] as $body) {
            $http = new QueueClient([new Response(200, [], $body)]);
            self::assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->themeStyles()->variations('theme'),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (
            [
                ['settings' => ['a'], 'styles' => []],
                ['settings' => [], 'styles' => ['a']],
                ['settings' => [], 'styles' => [], 'title' => 1],
                ['settings' => [], 'styles' => [], 'version' => 0],
                ['settings' => [], 'styles' => [], 'version' => '3'],
                [0 => true, 'settings' => [], 'styles' => []],
            ] as $data
        ) {
            self::assertError(static fn() => ThemeStyleRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
    }

    /** @param callable(): mixed $action */
    private static function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
