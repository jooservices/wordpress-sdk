<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\MenuLocationRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MenuLocationsClientTest extends TestCase
{
    public function testCollectionAndItemAreTypedAndKeyedByLocation(): void
    {
        $raw = ['name' => 'header', 'description' => 'Header navigation', 'menu' => 17, 'plugin' => 'kept'];
        $http = new QueueClient([
            new Response(200, [], json_encode(['header' => $raw], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($raw, JSON_THROW_ON_ERROR)),
        ]);
        $locations = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuLocations();
        $listed = $locations->list('edit');
        self::assertSame(['header'], array_keys($listed));
        self::assertInstanceOf(MenuLocationRecord::class, $listed['header']);
        self::assertSame('Header navigation', $listed['header']->description);
        self::assertSame(17, $listed['header']->menu);
        self::assertSame('kept', $listed['header']->additional['plugin']);
        self::assertSame('header', $locations->get('header', 'view', 'menu')->name);
        self::assertSame(
            ['/wp-json/wp/v2/menu-locations', '/wp-json/wp/v2/menu-locations/header'],
            array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests),
        );
        self::assertSame('context=edit', $http->requests[0]->getUri()->getQuery());
        self::assertSame('context=view&_fields=menu%2Cname', $http->requests[1]->getUri()->getQuery());
    }

    public function testEmptyCollectionAndSparseRecord(): void
    {
        $http = new QueueClient([
            new Response(200, [], '[]'),
            new Response(200, [], '{"name":"header"}'),
            new Response(200, [], '{"name":"header","menu":0}'),
            new Response(200, [], '{"name":"header","description":"Header"}'),
        ]);
        $locations = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuLocations();
        self::assertSame([], $locations->list());
        $sparse = $locations->get('header', fields: ['name']);
        self::assertNull($sparse->description);
        self::assertNull($sparse->menu);
        self::assertSame([], $sparse->additional);
        self::assertSame(0, $locations->get('header')->menu);
        self::assertSame('Header', $locations->get('header', fields: ['description'])->description);
        self::assertSame('context=view&_fields%5B0%5D=name', $http->requests[1]->getUri()->getQuery());
        self::assertSame('context=view', $http->requests[2]->getUri()->getQuery());
        self::assertSame(
            'context=view&_fields%5B0%5D=description&_fields%5B1%5D=name',
            $http->requests[3]->getUri()->getQuery(),
        );
    }

    public function testNumericOnlyLocationSlugRetainsItsRecord(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"123":{"name":123,"description":"Numeric","menu":0}}'),
        ]);
        $locations = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuLocations();
        self::assertSame('123', $locations->list()[123]->name);
    }

    public function testCollectionAllowsRegisteredNameOutsideItemRoutePattern(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"footer.links":{"name":"footer.links","description":"Footer","menu":0}}'),
        ]);
        $locations = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuLocations();
        self::assertSame('footer.links', $locations->list()['footer.links']->name);
        $this->assertError(static fn() => $locations->get('footer.links'), 'wordpresssdk.request.invalid');
    }

    public function testInvalidSlugsAndResponsesAreRejected(): void
    {
        $locations = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([])))->menuLocations();
        foreach (['', '../admin', 'header/other', 'white space', 'café'] as $slug) {
            $this->assertError(static fn() => $locations->get($slug), 'wordpresssdk.request.invalid');
        }
        foreach (
            [
                ['name' => 'wrong'], ['name' => 'header', 'description' => 5],
                ['name' => 'header', 'menu' => '17'], [],
            ] as $data
        ) {
            $this->assertError(
                static fn() => MenuLocationRecord::fromWordPress($data, 'header'),
                'wordpresssdk.response.invalid',
            );
        }
        $this->assertError(
            static fn() => MenuLocationRecord::fromWordPress(['name' => 'header'], ''),
            'wordpresssdk.response.invalid',
        );
        foreach (
            ['null', '[{"name":"header"}]', '{"header":"bad"}',
            '{"":{"name":""}}', '{"header":{"name":"other"}}'] as $json
        ) {
            $bad = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
                new Response(200, [], $json),
            ])))->menuLocations();
            $this->assertError(static fn() => $bad->list(), 'wordpresssdk.response.invalid');
        }
        $badItem = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
            new Response(200, [], '[]'),
        ])))->menuLocations();
        $this->assertError(static fn() => $badItem->get('header'), 'wordpresssdk.response.invalid');
        $nullItem = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
            new Response(200, [], 'null'),
        ])))->menuLocations();
        $this->assertError(static fn() => $nullItem->get('header'), 'wordpresssdk.response.invalid');
    }

    public function testUpstreamPermissionAndMissingErrorsStayDistinct(): void
    {
        $http = new QueueClient([
            new Response(403, [], '{"code":"rest_cannot_view","message":"Forbidden"}'),
            new Response(404, [], '{"code":"rest_menu_location_invalid","message":"Missing"}'),
        ]);
        $locations = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuLocations();
        $this->assertError(static fn() => $locations->list(), 'wordpresssdk.auth.forbidden');
        $this->assertError(static fn() => $locations->get('unknown'), 'wordpresssdk.resource.missing');
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
