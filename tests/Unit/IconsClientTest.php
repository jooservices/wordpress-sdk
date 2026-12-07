<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\IconCollectionRecord;
use JOOservices\WordPressSdk\Dto\IconRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class IconsClientTest extends TestCase
{
    public function testCollectionsAndIconsUseTypedRoutesAndKeepSvg(): void
    {
        $collection = ['slug' => 'joo-icons', 'label' => 'JOO Icons', 'description' => 'Tiếng Việt'];
        $icon = ['name' => 'joo-icons/heart', 'label' => 'Heart', 'collection' => 'joo-icons',
            'content' => '<svg><path d="M1 2"/></svg>'];
        $http = new QueueClient([
            self::response([$collection], 1), self::response($collection), self::response($collection),
            new Response(200, [], '{"methods":["GET"],"schema":{}}'),
            self::response([$icon], 1), self::response([$icon], 1), self::response($icon),
        ]);
        $site = new SiteClient('https://example.test', $http);
        $collections = $site->iconCollections();
        $icons = $site->icons();

        self::assertInstanceOf(IconCollectionRecord::class, $collections->list(1, ['search' => 'JOO'])->items[0]);
        self::assertSame($collection, $collections->get('joo-icons', ['context' => 'edit'])->data);
        self::assertSame('Tiếng Việt', $collections->get('joo-icons')->description);
        self::assertInstanceOf(IconRecord::class, $icons->list(1, ['collection' => 'joo-icons'])->items[0]);
        self::assertSame($icon['content'], $icons->inCollection('joo-icons')->items[0]->content);
        self::assertSame($icon, $icons->get('joo-icons/heart')->data);
        self::assertSame('/wp-json/wp/v2/icon-collections', $http->requests[0]->getUri()->getPath());
        self::assertSame('search=JOO&page=1', $http->requests[0]->getUri()->getQuery());
        self::assertSame('/wp-json/wp/v2/icon-collections/joo-icons', $http->requests[1]->getUri()->getPath());
        self::assertSame('OPTIONS', $http->requests[3]->getMethod());
        self::assertSame('/wp-json/wp/v2/icon-collections', $http->requests[3]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/icons', $http->requests[4]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/icons/joo-icons', $http->requests[5]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/icons/joo-icons/heart', $http->requests[6]->getUri()->getPath());
    }

    public function testEmptyListsAndSparseRecords(): void
    {
        $http = new QueueClient([
            self::response([], 0), self::response([], 0),
            self::response(['slug' => 'joo-icons']), self::response(['name' => 'joo-icons/heart']),
        ]);
        $site = new SiteClient('https://example.test', $http);
        self::assertSame([], $site->iconCollections()->list()->items);
        self::assertSame([], $site->icons()->list()->items);
        self::assertNull($site->iconCollections()->get('joo-icons', ['_fields' => 'slug'])->label);
        self::assertNull($site->icons()->get('joo-icons/heart', ['_fields' => 'name'])->content);
    }

    public function testInvalidInputsFailBeforeNetwork(): void
    {
        $http = new RecordingClient(self::response([]));
        $site = new SiteClient('https://example.test', $http);
        foreach (
            [
            static fn() => $site->iconCollections()->list(0),
            static fn() => $site->iconCollections()->list(1, ['page' => 2]),
            static fn() => $site->iconCollections()->get('../x'),
            static fn() => $site->icons()->list(0),
            static fn() => $site->icons()->list(1, ['page' => 2]),
            static fn() => $site->icons()->list(1, ['collection' => '../x']),
            static fn() => $site->icons()->list(1, ['collection' => 7]),
            static fn() => $site->icons()->inCollection('../x'),
            static fn() => $site->icons()->inCollection('joo-icons', 0),
            static fn() => $site->icons()->inCollection('joo-icons', 1, ['collection' => 'other']),
            static fn() => $site->icons()->get('../x'),
            static fn() => $site->icons()->get('joo-icons/heart/more'),
            ] as $action
        ) {
            $this->assertSdkError($action, null);
        }
        self::assertNull($http->request);
    }

    public function testMalformedResponsesAreRejected(): void
    {
        foreach (
            [
            ['[{"slug":"joo","label":7}]', static fn(SiteClient $site) => $site->iconCollections()->list()],
            ['{"slug":"other"}', static fn(SiteClient $site) => $site->iconCollections()->get('joo')],
            ['[]', static fn(SiteClient $site) => $site->iconCollections()->get('joo')],
            ['[{"name":"joo/icon","content":7}]', static fn(SiteClient $site) => $site->icons()->list()],
            ['{"name":"other/icon"}', static fn(SiteClient $site) => $site->icons()->get('joo/icon')],
            ['[]', static fn(SiteClient $site) => $site->icons()->get('joo/icon')],
            ] as [$body, $action]
        ) {
            $site = new SiteClient('https://example.test', new QueueClient([new Response(200, [], $body)]));
            $this->assertSdkError(static fn() => $action($site), 'wordpresssdk.response.invalid');
        }
        foreach (
            [
            static fn() => IconCollectionRecord::fromWordPress(['slug' => 'joo', 'description' => 3]),
            static fn() => IconCollectionRecord::fromWordPress(['slug' => 'joo', 0 => 'bad']),
            static fn() => IconRecord::fromWordPress(['name' => 'joo/icon', 'collection' => 3]),
            static fn() => IconRecord::fromWordPress(['name' => 'joo/icon', 'label' => 3]),
            static fn() => IconRecord::fromWordPress(['name' => 'joo/icon', 0 => 'bad']),
            ] as $action
        ) {
            $this->assertSdkError($action, 'wordpresssdk.response.invalid');
        }
    }

    public function testWordPressErrorsStayDistinct(): void
    {
        foreach (
            [
            [404, 'rest_no_route', 'wordpresssdk.route.unavailable'],
            [404, 'rest_icon_not_found', 'wordpresssdk.resource.missing'],
            [401, 'rest_forbidden', 'wordpresssdk.auth.unauthorized'],
            [403, 'rest_forbidden', 'wordpresssdk.auth.forbidden'],
            ] as [$status, $wpCode, $sdkCode]
        ) {
            $site = new SiteClient('https://example.test', new QueueClient([
                new Response($status, [], json_encode(['code' => $wpCode], JSON_THROW_ON_ERROR)),
            ]));
            $this->assertSdkError(static fn() => $site->icons()->get('joo/icon'), $sdkCode);
        }
    }

    public function testCollectionFilterRequiresRegisteredRoute(): void
    {
        $http = new QueueClient([new Response(200, [], '[]')]);
        $site = new SiteClient('https://example.test', $http);
        $this->assertSdkError(
            static fn() => $site->icons()->list(1, ['collection' => 'core']),
            'wordpresssdk.route.unavailable',
        );
        self::assertCount(1, $http->requests);
        self::assertSame('OPTIONS', $http->requests[0]->getMethod());
    }

    /** @param mixed $data */
    private static function response(mixed $data, ?int $total = null): Response
    {
        $headers = $total === null ? [] : [
            'X-WP-Total' => (string) $total,
            'X-WP-TotalPages' => (string) ($total > 0 ? 1 : 0),
        ];
        return new Response(200, $headers, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function assertSdkError(callable $action, ?string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            if ($expected !== null) {
                self::assertSame($expected, $error->errorCode());
            }
        }
    }
}
