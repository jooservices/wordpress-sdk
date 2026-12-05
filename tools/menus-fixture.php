<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MenuWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed Composer consumer verifies classic menu CRUD against independent REST. */
function verifyMenuResources(
    SiteClient $admin,
    SiteClient $subscriber,
    string $url,
    string $password,
    int $postId,
): void {
    $menus = $admin->menus();
    $id = null;
    $suffix = bin2hex(random_bytes(4));
    try {
        $name = 'JOOWP-163 ' . $suffix;
        $created = $menus->create(new MenuWrite(
            name: $name,
            description: 'Menu <strong>định dạng</strong> ' . $suffix,
            slug: 'joowp-163-' . $suffix,
            locations: ['joowp_sdk_primary'],
            autoAdd: true,
            meta: [],
        ));
        $id = $created->id;
        requireConsumer(
            $created->name === $name
            && $created->autoAdd === true
            && $created->locations === ['joowp_sdk_primary'],
            'menu creation fields mismatch',
        );
        $raw = independentContentRead($url, 'joowp13_admin', $password, 'menus', $id, ['context' => 'edit']);
        requireConsumer(
            ($raw['name'] ?? null) === $name
            && ($raw['description'] ?? null) === 'Menu <strong>định dạng</strong> ' . $suffix
            && ($raw['locations'] ?? null) === ['joowp_sdk_primary']
            && ($raw['auto_add'] ?? null) === true,
            'independent menu create readback mismatch',
        );

        $collection = json_decode($admin->request('OPTIONS', 'wp/v2/menus')->body, true, 512, JSON_THROW_ON_ERROR);
        $item = json_decode($admin->request('OPTIONS', 'wp/v2/menus/' . $id)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($collection) && is_array($item), 'menu OPTIONS malformed');
        requireConsumer(
            ($collection['schema']['title'] ?? null) === 'nav_menu'
            && ($item['schema']['title'] ?? null) === 'nav_menu',
            'menu schema title drift',
        );
        $properties = array_keys($collection['schema']['properties'] ?? []);
        sort($properties);
        requireConsumer(
            $properties === ['auto_add', 'description', 'id', 'locations', 'meta', 'name', 'slug'],
            'menu response schema drift',
        );
        $expectedFilters = [
            'context', 'exclude', 'hide_empty', 'include', 'offset', 'order',
            'orderby', 'page', 'per_page', 'post', 'search', 'slug',
        ];
        $readArgs = array_keys($collection['endpoints'][0]['args'] ?? []);
        sort($readArgs);
        requireConsumer($readArgs === $expectedFilters, 'menu collection arguments drift');
        $createArgs = null;
        foreach ($collection['endpoints'] as $endpoint) {
            if (in_array('POST', $endpoint['methods'] ?? [], true)) {
                $createArgs = array_keys($endpoint['args'] ?? []);
            }
        }
        requireConsumer(is_array($createArgs), 'menu create method missing');
        sort($createArgs);
        requireConsumer(
            $createArgs === ['auto_add', 'description', 'locations', 'meta', 'name', 'slug'],
            'menu create arguments drift',
        );
        $getArgs = array_keys($item['endpoints'][0]['args'] ?? []);
        sort($getArgs);
        requireConsumer($getArgs === ['context', 'id'], 'menu item GET arguments drift');
        $seen = [];
        foreach ($item['endpoints'] as $endpoint) {
            foreach ($endpoint['methods'] ?? [] as $method) {
                $args = array_keys($endpoint['args'] ?? []);
                sort($args);
                if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                    requireConsumer(
                        $args === ['auto_add', 'description', 'id', 'locations', 'meta', 'name', 'slug'],
                        'menu ' . $method . ' arguments drift',
                    );
                    $seen[$method] = true;
                } elseif ($method === 'DELETE') {
                    requireConsumer($args === ['force', 'id'], 'menu DELETE arguments drift');
                    $seen[$method] = true;
                }
            }
        }
        requireConsumer(count($seen) === 4, 'menu item methods missing');

        $filters = [
            'context' => 'edit', 'exclude' => [$id], 'hide_empty' => false,
            'include' => [$id], 'offset' => 0, 'order' => 'desc', 'orderby' => 'id',
            'page' => 1, 'per_page' => 1, 'search' => $suffix,
            'slug' => [$created->slug],
        ];
        foreach ($filters as $key => $value) {
            $query = [$key => $value];
            try {
                $typed = $menus->list($query);
            } catch (WordPressSdkException $error) {
                throw new RuntimeException(
                    'consumer: menu filter ' . $key . ' failed: ' . $error->errorCode(),
                    previous: $error,
                );
            }
            $independent = independentContentRead($url, 'joowp13_admin', $password, 'menus', query: $query);
            requireConsumer(
                array_map(static fn($menu): int => $menu->id, $typed->items) === array_column($independent, 'id'),
                'menu filter ' . $key . ' mismatch',
            );
        }
        try {
            $menus->list(['post' => $postId]);
            throw new RuntimeException('consumer: menu post filter unexpectedly allowed');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'menu post filter error category');
        }
        $rawPostFilter = independentContentRead(
            $url,
            'joowp13_admin',
            $password,
            'menus',
            query: ['post' => $postId],
            expectedStatus: 403,
        );
        requireConsumer(is_string($rawPostFilter['code'] ?? null), 'menu post filter upstream error missing');
        requireConsumer(
            $menus->page(['search' => $suffix, 'per_page' => 1], 1)->items !== [],
            'menu paginator failed',
        );
        requireConsumer($menus->get($id, 'edit', 'name')->id === $id, 'menu sparse GET failed');
        requireConsumer(
            $menus->update($id, new MenuWrite(additional: ['id' => $id]))->id === $id,
            'menu body ID failed',
        );
        foreach (['update', 'replace', 'patch'] as $method) {
            $description = 'JOOWP-163 ' . $method . ' <em>định dạng</em>';
            requireConsumer(
                $menus->{$method}($id, new MenuWrite(description: $description))->id === $id,
                'menu ' . $method . ' failed',
            );
            $readback = independentContentRead($url, 'joowp13_admin', $password, 'menus', $id, ['context' => 'edit']);
            requireConsumer(
                ($readback['description'] ?? null) === $description,
                'menu ' . $method . ' formatting mismatch',
            );
        }
        try {
            $subscriber->menus()->create(new MenuWrite(name: 'Denied ' . $suffix));
            throw new RuntimeException('consumer: subscriber created menu');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'menu permission category');
        }
        try {
            $menus->create(new MenuWrite());
            throw new RuntimeException('consumer: nameless menu accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'menu validation category');
        }
        try {
            $menus->get(999999999);
            throw new RuntimeException('consumer: missing menu succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'menu missing category');
        }
        $deletedId = $id;
        $deletion = $menus->delete($deletedId);
        $id = null;
        requireConsumer($deletion->record->id === $deletedId, 'menu deletion mismatch');
        independentContentRead($url, 'joowp13_admin', $password, 'menus', $deletedId, expectedStatus: 404);
    } finally {
        if ($id !== null) {
            $menus->delete($id);
        }
    }
}
