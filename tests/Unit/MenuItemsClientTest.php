<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\MenuItemRecord;
use JOOservices\WordPressSdk\Dto\MenuItemDeletion;
use JOOservices\WordPressSdk\Dto\MenuItemWrite;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MenuItemsClientTest extends TestCase
{
    public function testSevenCrudMethodsAndTypedFields(): void
    {
        $http = new QueueClient([
            self::item(201), self::items(), self::items(), self::item(),
            self::item(), self::item(), self::item(),
            new Response(200, [], json_encode(['deleted' => true, 'previous' => self::data()], JSON_THROW_ON_ERROR)),
        ]);
        $items = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuItems();
        $record = $items->create(new MenuItemWrite(
            title: ['raw' => 'About <strong>us</strong>'],
            type: 'custom',
            url: 'https://example.test/about',
            menus: 7,
            parent: 0,
            menuOrder: 1,
            classes: ['nav'],
            xfn: [],
        ));
        self::assertSame(11, $record->id);
        self::assertSame(7, $record->menus);
        self::assertSame(1, $record->menuOrder);
        self::assertSame(0, $record->parent);
        self::assertSame('custom', $record->type);
        self::assertSame(['nav'], $record->classes);
        self::assertSame('preserved', $record->additional['extension']);
        self::assertInstanceOf(RawRenderedField::class, $record->title);
        self::assertSame('About <strong>us</strong>', $record->title->raw);
        self::assertSame(11, $items->list(['menus' => [7]])->items[0]->id);
        self::assertSame(11, $items->page(['_fields' => ['title']], 1)->items[0]->id);
        self::assertSame(11, $items->get(11, 'edit', 'title')->id);
        self::assertSame(11, $items->update(11, new MenuItemWrite(menuOrder: 2))->id);
        self::assertSame(11, $items->replace(11, new MenuItemWrite(description: 'new'))->id);
        self::assertSame(11, $items->patch(11, new MenuItemWrite(parent: 4))->id);
        $deletion = $items->delete(11);
        self::assertTrue($deletion->permanent);
        self::assertSame(11, $deletion->record->id);
        self::assertSame(
            ['POST', 'GET', 'GET', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests),
        );
        self::assertSame(
            ['/wp-json/wp/v2/menu-items', '/wp-json/wp/v2/menu-items', '/wp-json/wp/v2/menu-items',
                '/wp-json/wp/v2/menu-items/11', '/wp-json/wp/v2/menu-items/11', '/wp-json/wp/v2/menu-items/11',
                '/wp-json/wp/v2/menu-items/11', '/wp-json/wp/v2/menu-items/11'],
            array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests),
        );
        self::assertSame(
            '{"title":{"raw":"About <strong>us</strong>"},"type":"custom",'
                . '"url":"https://example.test/about","menus":7,"parent":0,'
                . '"menu_order":1,"classes":["nav"],"xfn":[]}',
            (string) $http->requests[0]->getBody(),
        );
        self::assertSame('context=edit&_fields=title%2Cid', $http->requests[3]->getUri()->getQuery());
        self::assertSame('force=1', $http->requests[7]->getUri()->getQuery());
    }

    public function testSparseAndOffsetReads(): void
    {
        $http = new QueueClient([self::items(), new Response(200, [], '{"id":11,"title":{"rendered":"About"}}')]);
        $items = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuItems();
        self::assertNull($items->list(['offset' => 1])->nextPage);
        $record = $items->get(11, fields: ['title']);
        self::assertNull($record->menus);
        self::assertNull($record->parent);
        self::assertNull($record->menuOrder);
        self::assertNull($record->type);
        self::assertSame([], $record->additional);
    }

    public function testNonPermanentDeletionReturnsTrashedRecord(): void
    {
        $http = new QueueClient([self::item()]);
        $items = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuItems();
        $deletion = $items->delete(11, false);
        self::assertFalse($deletion->permanent);
        self::assertSame(11, $deletion->record->id);
        self::assertSame('force=0', $http->requests[0]->getUri()->getQuery());
    }

    public function testEveryDocumentedMenuItemWriteFieldIsMapped(): void
    {
        $body = (new MenuItemWrite(
            title: 'Linked post',
            type: 'post_type',
            object: 'post',
            objectId: 8,
            url: 'https://example.test/post/8',
            menus: 7,
            parent: 0,
            menuOrder: 2,
            status: 'publish',
            description: 'Description',
            attrTitle: 'Tooltip',
            classes: ['one', 'two'],
            target: '_blank',
            xfn: ['friend'],
            meta: ['flag' => true],
            additional: ['plugin_field' => 'kept'],
        ))->toBody();
        self::assertSame(
            [
                'title' => 'Linked post', 'type' => 'post_type', 'object' => 'post', 'object_id' => 8,
                'url' => 'https://example.test/post/8', 'menus' => 7, 'parent' => 0,
                'menu_order' => 2, 'status' => 'publish', 'description' => 'Description',
                'attr_title' => 'Tooltip', 'classes' => ['one', 'two'], 'target' => '_blank',
                'xfn' => ['friend'], 'meta' => ['flag' => true], 'plugin_field' => 'kept',
            ],
            $body,
        );
    }

    public function testInvalidInputAndMalformedResponses(): void
    {
        foreach (
            [
            new MenuItemWrite(title: ['rendered' => 'wrong']),
            new MenuItemWrite(classes: ['bad' => 'class']),
            new MenuItemWrite(xfn: [1]),
            new MenuItemWrite(title: 'A', additional: ['title' => 'B']),
            ] as $write
        ) {
            $this->assertError(static fn() => $write->toBody(), 'wordpresssdk.request.invalid');
        }
        foreach (
            [
                ['id' => 0], ['id' => 11, 'menus' => '7'], ['id' => 11, 'classes' => ['bad' => 'class']],
            ['id' => 11, 'xfn' => [1]], ['id' => 11, 'title' => ['rendered' => 1]],
                ['id' => 11, 'title' => ['not an object']], ['id' => 11, 'title' => 3],
                ['id' => 11, 'type' => 3], ['id' => 11, 'invalid' => 'no'],
                ['id' => 11, 'meta' => 'bad'],
            ] as $data
        ) {
            $this->assertError(static fn() => MenuItemRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
        $http = new QueueClient([new Response(200, [], '[]')]);
        $items = (new SiteClient(new SiteConfig('https://example.test'), $http))->menuItems();
        $this->assertError(static fn() => $items->get(0), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => $items->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertError(
            static fn() => $items->update(11, new MenuItemWrite(additional: ['id' => 12])),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(static fn() => $items->get(11), 'wordpresssdk.response.invalid');
        $this->assertError(
            static fn() => MenuItemDeletion::fromWordPress(['deleted' => false, 'previous' => self::data()]),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => MenuItemDeletion::fromWordPress(['deleted' => true, 'previous' => 'bad']),
            'wordpresssdk.response.invalid',
        );
        $badDelete = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
            new Response(200, [], 'null'),
        ])))->menuItems();
        $this->assertError(static fn() => $badDelete->delete(11), 'wordpresssdk.response.invalid');
        $badCreate = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
            new Response(201, [], 'null'),
        ])))->menuItems();
        $this->assertError(
            static fn() => $badCreate->create(new MenuItemWrite(title: 'A')),
            'wordpresssdk.response.invalid',
        );
        $numbered = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
            self::items(),
        ])))->menuItems();
        self::assertSame(11, $numbered->list(['page' => '1'])->items[0]->id);
    }

    /** @return array<string, mixed> */
    private static function data(): array
    {
        return [
            'id' => 11, 'title' => ['raw' => 'About <strong>us</strong>', 'rendered' => 'About <strong>us</strong>'],
            'type' => 'custom', 'type_label' => 'Custom Link', 'object' => 'custom', 'object_id' => 0,
            'url' => 'https://example.test/about', 'menus' => 7, 'parent' => 0, 'menu_order' => 1,
            'status' => 'publish', 'description' => '<em>intro</em>', 'attr_title' => 'About',
            'classes' => ['nav'], 'target' => '', 'xfn' => [], 'meta' => [], 'invalid' => false,
            'extension' => 'preserved',
        ];
    }

    private static function item(int $status = 200): Response
    {
        return new Response($status, [], json_encode(self::data(), JSON_THROW_ON_ERROR));
    }

    private static function items(): Response
    {
        return new Response(
            200,
            ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'],
            json_encode([self::data()], JSON_THROW_ON_ERROR)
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
