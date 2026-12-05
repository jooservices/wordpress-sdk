<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\MenuRecord;
use JOOservices\WordPressSdk\Dto\MenuWrite;
use JOOservices\WordPressSdk\Dto\TermRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MenusClientTest extends TestCase
{
    public function testSevenMethodsAndTypedMenuFields(): void
    {
        $http = new QueueClient([
            self::menu(201), self::menuList(), self::menuList(), self::menu(),
            self::menu(), self::menu(), self::menu(),
            new Response(200, [], json_encode([
                'deleted' => true,
                'previous' => ['id' => 5, 'name' => 'Menu', 'locations' => ['header'], 'auto_add' => false],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $menus = (new SiteClient(new SiteConfig('https://example.test'), $http))->menus();
        $record = $menus->create(new MenuWrite(name: 'Menu', locations: ['header'], autoAdd: false));
        self::assertSame(5, $record->id);
        self::assertSame(['header'], $record->locations);
        self::assertFalse($record->autoAdd);
        self::assertSame('kept', $record->additional['custom']);
        self::assertSame('https://example.test/menu', $record->link);
        self::assertSame(2, $record->count);
        self::assertSame(0, $record->parent);
        self::assertSame('nav_menu', $record->taxonomy);
        self::assertSame(5, $menus->list(['search' => 'Menu'])->items[0]->id);
        self::assertSame(5, $menus->page(['_fields' => ['name']], 1)->items[0]->id);
        self::assertSame(5, $menus->get(5, 'edit', 'name')->id);
        self::assertSame(5, $menus->update(5, new MenuWrite(description: '<b>one</b>'))->id);
        self::assertSame(5, $menus->replace(5, new MenuWrite(description: '<i>two</i>'))->id);
        self::assertSame(5, $menus->patch(5, new MenuWrite(description: '<em>three</em>'))->id);
        self::assertSame(['header'], $menus->delete(5)->record->locations);
        self::assertSame(
            ['POST', 'GET', 'GET', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests),
        );
        self::assertSame(
            ['/wp-json/wp/v2/menus', '/wp-json/wp/v2/menus', '/wp-json/wp/v2/menus',
                '/wp-json/wp/v2/menus/5', '/wp-json/wp/v2/menus/5', '/wp-json/wp/v2/menus/5',
                '/wp-json/wp/v2/menus/5', '/wp-json/wp/v2/menus/5'],
            array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests),
        );
        self::assertSame(
            '{"name":"Menu","locations":["header"],"auto_add":false}',
            (string) $http->requests[0]->getBody(),
        );
        self::assertSame('context=edit&_fields=name%2Cid', $http->requests[3]->getUri()->getQuery());
        self::assertSame('force=1', $http->requests[7]->getUri()->getQuery());
    }

    public function testOffsetAndSparseMenuProjection(): void
    {
        $http = new QueueClient([self::menuList(), new Response(200, [], '{"id":5,"name":"Menu"}')]);
        $menus = (new SiteClient(new SiteConfig('https://example.test'), $http))->menus();
        self::assertNull($menus->list(['offset' => 2])->nextPage);
        self::assertSame('offset=2', $http->requests[0]->getUri()->getQuery());
        $record = $menus->get(5, fields: ['name']);
        self::assertNull($record->locations);
        self::assertNull($record->autoAdd);
        self::assertNull($record->meta);
        self::assertNull($record->link);
        self::assertNull($record->count);
        self::assertNull($record->parent);
        self::assertNull($record->taxonomy);
        self::assertSame([], $record->additional);
    }

    public function testInvalidMenuWriteAndResponseFields(): void
    {
        $this->assertError(
            static fn() => new MenuWrite(locations: ['bad' => 'header']),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(static fn() => new MenuWrite(locations: [1]), 'wordpresssdk.request.invalid');
        $this->assertError(
            static fn() => (new MenuWrite(additional: ['parent' => 1]))->toTermWrite(),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => (new MenuWrite(locations: [], additional: ['locations' => []]))->toTermWrite(),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => (new MenuWrite(autoAdd: false, additional: ['auto_add' => true]))->toTermWrite(),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => (new MenuWrite(name: 'A', additional: ['name' => 'B']))->toTermWrite()->toBody(),
            'wordpresssdk.request.invalid',
        );
        foreach (
            [
            ['id' => 5, 'taxonomy' => 'wrong'],
            ['id' => 5, 'locations' => 'header'],
            ['id' => 5, 'locations' => ['bad' => 'header']],
            ['id' => 5, 'locations' => [1]],
            ['id' => 5, 'auto_add' => 'yes'],
            ] as $data
        ) {
            $this->assertError(
                static fn() => MenuRecord::fromTerm(TermRecord::fromWordPress($data)),
                'wordpresssdk.response.invalid',
            );
        }
    }

    public function testInvalidMenuRouteAndMalformedResponse(): void
    {
        $http = new QueueClient([new Response(200, [], '[]')]);
        $menus = (new SiteClient(new SiteConfig('https://example.test'), $http))->menus();
        $this->assertError(static fn() => $menus->get(0), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => $menus->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertError(
            static fn() => $menus->update(5, new MenuWrite(additional: ['id' => 6])),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(static fn() => $menus->get(5), 'wordpresssdk.response.invalid');
    }

    private static function menu(int $status = 200): Response
    {
        return new Response($status, [], json_encode([
            'id' => 5,
            'name' => 'Menu',
            'slug' => 'menu',
            'description' => '<strong>text</strong>',
            'locations' => ['header'],
            'auto_add' => false,
            'meta' => [],
            'link' => 'https://example.test/menu',
            'count' => 2,
            'parent' => 0,
            'taxonomy' => 'nav_menu',
            'custom' => 'kept',
        ], JSON_THROW_ON_ERROR));
    }

    private static function menuList(): Response
    {
        return new Response(
            200,
            ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'],
            '[{"id":5,"name":"Menu","locations":["header"]}]',
        );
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
