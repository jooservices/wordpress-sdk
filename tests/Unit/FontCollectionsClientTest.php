<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\FontCollectionRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class FontCollectionsClientTest extends TestCase
{
    public function testListAndDetailKeepTypedAndFullData(): void
    {
        $item = self::record();
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], self::json([$item])),
            new Response(200, [], self::json($item)),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->fontCollections();

        $page = $client->list(1, ['context' => 'edit', 'per_page' => 1]);
        self::assertSame(1, $page->total);
        self::assertInstanceOf(FontCollectionRecord::class, $page->items[0]);
        self::assertSame($item, $page->items[0]->data);
        self::assertSame('JOO System Fonts', $page->items[0]->name);
        self::assertSame($item['font_families'], $page->items[0]->fontFamilies);
        self::assertSame($item, $client->get('joowp-system-fonts', ['context' => 'edit'])->data);
        self::assertSame('GET', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/font-collections', $http->requests[0]->getUri()->getPath());
        self::assertSame('context=edit&per_page=1&page=1', $http->requests[0]->getUri()->getQuery());
        self::assertSame(
            '/wp-json/wp/v2/font-collections/joowp-system-fonts',
            $http->requests[1]->getUri()->getPath(),
        );
        self::assertSame('context=edit', $http->requests[1]->getUri()->getQuery());
    }

    public function testEmptyCollectionAndProjection(): void
    {
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '0', 'X-WP-TotalPages' => '0'], '[]'),
            new Response(200, [], '{"slug":"joowp-system-fonts"}'),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->fontCollections();
        self::assertSame([], $client->list()->items);
        $record = $client->get('joowp-system-fonts', ['_fields' => 'slug']);
        self::assertNull($record->name);
        self::assertNull($record->categories);
        self::assertNull($record->fontFamilies);
    }

    public function testInvalidRequestsFailBeforeNetwork(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->fontCollections();
        foreach (
            [
                [static fn() => $client->list(0), 'wordpresssdk.pagination.invalid'],
                [static fn() => $client->list(1, ['page' => 2]), 'wordpresssdk.pagination.invalid'],
                [static fn() => $client->get('../secret'), 'wordpresssdk.request.invalid'],
                [static fn() => $client->get('Bad Slug'), 'wordpresssdk.request.invalid'],
            ] as [$action, $code]
        ) {
            $this->assertSdkError($action, $code);
        }
        self::assertNull($http->request);
    }

    public function testMalformedRecordAndMismatchedSlugAreRejected(): void
    {
        foreach (
            [
                ['[]', 'get'],
                ['{"slug":"other"}', 'get'],
                ['{"slug":"joowp-system-fonts","categories":"bad"}', 'get'],
                ['[{"slug":"joowp-system-fonts","name":7}]', 'list'],
            ] as [$body, $operation]
        ) {
            $http = new QueueClient([new Response(200, [], $body)]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->fontCollections();
            $this->assertSdkError(
                static fn() => $operation === 'get'
                    ? $client->get('joowp-system-fonts')
                    : $client->list(),
                'wordpresssdk.response.invalid',
            );
        }
    }

    public function testRecordRejectsInvalidNestedAndTopLevelShapes(): void
    {
        foreach (
            [
                ['slug' => 'x', 'categories' => ['bad']],
                ['slug' => 'x', 'font_families' => ['bad' => 'shape']],
                ['slug' => 'x', 0 => 'bad'],
                ['slug' => ''],
            ] as $data
        ) {
            $this->assertSdkError(
                static fn() => FontCollectionRecord::fromWordPress($data),
                'wordpresssdk.response.invalid',
            );
        }
    }

    public function testWordPressErrorsRemainDistinct(): void
    {
        foreach (
            [
                [401, 'rest_cannot_read', 'wordpresssdk.auth.unauthorized'],
                [403, 'rest_cannot_read', 'wordpresssdk.auth.forbidden'],
                [404, 'rest_font_collection_not_found', 'wordpresssdk.resource.missing'],
            ] as [$status, $wpCode, $sdkCode]
        ) {
            $http = new QueueClient([new Response($status, [], self::json(['code' => $wpCode]))]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->fontCollections();
            $this->assertSdkError(static fn() => $client->get('missing'), $sdkCode);
        }
    }

    /** @return array<string, mixed> */
    private static function record(): array
    {
        return [
            'slug' => 'joowp-system-fonts', 'name' => 'JOO System Fonts',
            'description' => 'Bộ font hệ thống thử nghiệm.',
            'categories' => [['name' => 'Sans Serif', 'slug' => 'sans-serif']],
            'font_families' => [[
                'font_family_settings' => ['name' => 'System UI', 'slug' => 'joowp-system-ui',
                    'fontFamily' => 'system-ui, sans-serif'],
                'categories' => ['sans-serif'],
            ]],
        ];
    }

    /** @param mixed $value */
    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function assertSdkError(callable $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
