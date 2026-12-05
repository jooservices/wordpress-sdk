<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MenuItemWrite;
use JOOservices\WordPressSdk\Dto\MenuWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed-package consumer verifies classic menu item relationships against independent REST. */
function verifyMenuItemResources(SiteClient $admin, SiteClient $subscriber, string $url, string $password): void
{
    $menus = $admin->menus();
    $items = $admin->menuItems();
    $menuId = null;
    $itemIds = [];
    $suffix = bin2hex(random_bytes(4));
    try {
        $menuId = $menus->create(new MenuWrite(name: 'JOOWP-164 ' . $suffix))->id;
        $first = $items->create(new MenuItemWrite(
            title: 'Trang <strong>đầu</strong> ' . $suffix,
            type: 'custom', url: $url . '/first-' . $suffix,
            menus: $menuId, menuOrder: 1, description: 'Mô tả <em>đúng</em>',
            classes: ['nav-primary'], target: '', xfn: [], meta: [],
        ));
        $itemIds[] = $first->id;
        requireConsumer($first->menus === $menuId && $first->parent === 0, 'menu item create relationship mismatch');
        $collectionOptions = json_decode($admin->request('OPTIONS', 'wp/v2/menu-items')->body, true, 512, JSON_THROW_ON_ERROR);
        $itemOptions = json_decode($admin->request('OPTIONS', 'wp/v2/menu-items/' . $first->id)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($collectionOptions) && is_array($itemOptions), 'menu item OPTIONS malformed');
        $schemaKeys = array_keys($collectionOptions['schema']['properties'] ?? []);
        sort($schemaKeys);
        requireConsumer($schemaKeys === [
            'attr_title', 'classes', 'description', 'id', 'invalid', 'menu_order', 'menus', 'meta',
            'object', 'object_id', 'parent', 'status', 'target', 'title', 'type', 'type_label', 'url', 'xfn',
        ], 'menu item response schema drift');
        requireConsumer(
            ($collectionOptions['schema']['properties']['menus']['type'] ?? null) === 'integer'
            && ($collectionOptions['schema']['properties']['parent']['type'] ?? null) === 'integer'
            && ($collectionOptions['schema']['properties']['menu_order']['type'] ?? null) === 'integer',
            'menu item relationship schema drift',
        );
        $expectedWriteArgs = [
            'attr_title', 'classes', 'description', 'menu_order', 'menus', 'meta', 'object',
            'object_id', 'parent', 'status', 'target', 'title', 'type', 'url', 'xfn',
        ];
        $expectedCollectionArgs = [
            'after', 'before', 'context', 'exclude', 'include', 'menu_order', 'menus', 'menus_exclude',
            'modified_after', 'modified_before', 'offset', 'order', 'orderby', 'page', 'per_page',
            'search', 'search_columns', 'search_semantics', 'slug', 'status', 'tax_relation',
        ];
        $observed = [];
        foreach ([$collectionOptions, $itemOptions] as $options) {
            foreach ($options['endpoints'] ?? [] as $endpoint) {
                foreach ($endpoint['methods'] ?? [] as $method) {
                    $args = array_keys($endpoint['args'] ?? []);
                    sort($args);
                    $expected = match ($method) {
                        'GET' => isset($endpoint['args']['id']) ? ['context', 'id'] : $expectedCollectionArgs,
                        'POST', 'PUT', 'PATCH' => isset($endpoint['args']['id'])
                            ? array_merge($expectedWriteArgs, ['id']) : $expectedWriteArgs,
                        'DELETE' => ['force', 'id'],
                        default => [],
                    };
                    sort($expected);
                    requireConsumer($args === $expected, 'menu item ' . $method . ' OPTIONS arguments drift');
                    $observed[] = $method;
                }
            }
        }
        sort($observed);
        requireConsumer($observed === ['DELETE', 'GET', 'GET', 'PATCH', 'POST', 'POST', 'PUT'],
            'menu item REST methods drift');
        $second = $items->create(new MenuItemWrite(
            title: 'Trang con ' . $suffix, type: 'custom',
            url: $url . '/child-' . $suffix,
            menus: $menuId, parent: $first->id, menuOrder: 2,
        ));
        $itemIds[] = $second->id;
        $raw = independentContentRead($url, 'joowp13_admin', $password, 'menu-items', $second->id, ['context' => 'edit']);
        requireConsumer(
            ($raw['menus'] ?? null) === $menuId
            && ($raw['parent'] ?? null) === $first->id
            && ($raw['menu_order'] ?? null) === 2,
            'independent menu child relationship mismatch',
        );
        $rawFirst = independentContentRead($url, 'joowp13_admin', $password, 'menu-items', $first->id, ['context' => 'edit']);
        requireConsumer(
            ($rawFirst['title']['raw'] ?? null) === 'Trang <strong>đầu</strong> ' . $suffix
            && ($rawFirst['description'] ?? null) === 'Mô tả đúng'
            && ($rawFirst['classes'] ?? null) === ['nav-primary'],
            'menu item title, description or classes changed unexpectedly',
        );
        $listed = $items->list(['context' => 'edit', 'menus' => [$menuId], 'orderby' => 'menu_order', 'order' => 'asc']);
        requireConsumer(
            array_map(static fn($item): int => $item->id, $listed->items) === [$first->id, $second->id],
            'menu item ordering mismatch',
        );
        requireConsumer($items->page(['menus' => [$menuId], 'per_page' => 1], 1)->items[0]->id === $first->id,
            'menu item paginator mismatch');
        requireConsumer($items->get($first->id, 'edit', ['title'])->id === $first->id,
            'menu item sparse read mismatch');
        foreach (['update', 'replace', 'patch'] as $method) {
            $description = 'JOOWP-164 ' . $method . ' <em>định dạng</em>';
            requireConsumer(
                $items->{$method}($first->id, new MenuItemWrite(description: $description))->id === $first->id,
                'menu item ' . $method . ' failed',
            );
            $readback = independentContentRead($url, 'joowp13_admin', $password, 'menu-items', $first->id,
                ['context' => 'edit']);
            requireConsumer(($readback['description'] ?? null) === strip_tags($description),
                'menu item ' . $method . ' sanitization mismatch');
        }
        try {
            $subscriber->menuItems()->create(new MenuItemWrite(
                title: 'Denied', type: 'custom', url: $url, menus: $menuId,
            ));
            throw new RuntimeException('consumer: subscriber created menu item');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'menu item permission category');
        }
        try {
            $items->get(999999999);
            throw new RuntimeException('consumer: missing menu item succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'menu item missing category');
        }
        try {
            $items->create(new MenuItemWrite(
                title: 'Invalid', type: 'custom', url: $url, menus: $menuId, menuOrder: 0,
            ));
            throw new RuntimeException('consumer: invalid menu item order accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed',
                'menu item validation category');
        }
        while ($itemIds !== []) {
            $itemId = $itemIds[count($itemIds) - 1];
            $deletion = $items->delete($itemId);
            array_pop($itemIds);
            requireConsumer($deletion->record->id === $itemId, 'menu item deletion mismatch');
            independentContentRead($url, 'joowp13_admin', $password, 'menu-items', $itemId, expectedStatus: 404);
        }
    } finally {
        foreach (array_reverse($itemIds) as $itemId) {
            $items->delete($itemId);
        }
        if ($menuId !== null) {
            $menus->delete($menuId);
        }
    }
}
