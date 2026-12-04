<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TagWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed-package consumer flow for stock nonhierarchical tags. */
function verifyTagResources(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    int $postId,
): void {
    $tags = $admin->tags();
    $ids = [];
    try {
        $suffix = bin2hex(random_bytes(4));
        $first = $tags->create(new TagWrite(
            name: 'JOOWP-120 first ' . $suffix,
            description: 'A <strong>formatted</strong> tag',
            slug: 'joowp-120-first-' . $suffix,
            meta: [],
        ));
        $ids[] = $first->id;
        $second = $tags->create(new TagWrite(name: 'JOOWP-120 second ' . $suffix));
        $ids[] = $second->id;
        requireConsumer($first->taxonomy === 'post_tag' && $first->parent === null, 'tag taxonomy or hierarchy mismatch');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'tags', $first->id, ['context' => 'edit']);
        requireConsumer(
            ($raw['slug'] ?? null) === 'joowp-120-first-' . $suffix
            && ($raw['description'] ?? null) === 'A <strong>formatted</strong> tag',
            'independent tag creation mismatch',
        );
        requireConsumer($tags->get($first->id, 'edit')->id === $first->id, 'tag GET failed');
        requireConsumer($tags->get($first->id, 'edit', 'name')->id === $first->id, 'tag projection failed');

        $collection = json_decode($admin->request('OPTIONS', 'wp/v2/tags')->body, true, 512, JSON_THROW_ON_ERROR);
        $item = json_decode($admin->request('OPTIONS', 'wp/v2/tags/' . $first->id)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($collection) && is_array($item), 'tag OPTIONS invalid');
        $expected = ['context', 'exclude', 'hide_empty', 'include', 'offset', 'order', 'orderby', 'page', 'per_page', 'post', 'search', 'slug'];
        $getArgs = $collection['endpoints'][0]['args'] ?? null;
        requireConsumer(is_array($getArgs), 'tag collection GET OPTIONS missing');
        $advertised = array_keys($getArgs);
        sort($advertised);
        requireConsumer($advertised === $expected, 'tag collection arguments drift');
        $filters = [
            'context' => 'edit', 'exclude' => [$first->id], 'hide_empty' => false,
            'include' => [$first->id], 'offset' => 1, 'order' => 'desc',
            'orderby' => 'id', 'page' => 1, 'per_page' => 1,
            'post' => $postId, 'search' => $suffix, 'slug' => [$first->slug],
        ];
        foreach ($filters as $name => $value) {
            $query = [$name => $value];
            $typed = $tags->list($query);
            $independent = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'tags', query: $query);
            requireConsumer(array_map(static fn($tag): int => $tag->id, $typed->items) === array_column($independent, 'id'), 'tag filter ' . $name . ' mismatch');
        }
        requireConsumer($tags->page(['search' => $suffix, 'per_page' => 1], 1)->items !== [], 'tag paginator failed');
        $itemGet = $item['endpoints'][0]['args'] ?? null;
        requireConsumer(is_array($itemGet), 'tag item GET OPTIONS missing');
        $names = array_keys($itemGet);
        sort($names);
        requireConsumer($names === ['context', 'id'], 'tag item GET arguments drift');
        $expectedWrite = ['description', 'id', 'meta', 'name', 'slug'];
        $expectedDelete = ['force', 'id'];
        $seen = [];
        foreach ($item['endpoints'] as $endpoint) {
            foreach ($endpoint['methods'] ?? [] as $method) {
                $args = array_keys($endpoint['args'] ?? []);
                sort($args);
                if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                    requireConsumer($args === $expectedWrite, 'tag ' . $method . ' arguments drift');
                    $seen[$method] = true;
                } elseif ($method === 'DELETE') {
                    requireConsumer($args === $expectedDelete, 'tag DELETE arguments drift');
                    $seen[$method] = true;
                }
            }
        }
        requireConsumer(count($seen) === 4, 'tag item operations missing');
        $createArgs = null;
        foreach ($collection['endpoints'] as $endpoint) {
            if (in_array('POST', $endpoint['methods'] ?? [], true)) {
                $createArgs = array_keys($endpoint['args'] ?? []);
            }
        }
        requireConsumer(is_array($createArgs), 'tag create OPTIONS missing');
        sort($createArgs);
        requireConsumer($createArgs === ['description', 'meta', 'name', 'slug'], 'tag create arguments drift');
        requireConsumer($tags->update($first->id, new TagWrite(additional: ['id' => $first->id]))->id === $first->id, 'tag item ID body failed');
        foreach (['update', 'replace', 'patch'] as $method) {
            $description = 'JOOWP-120 ' . $method . ' <em>formatted</em>';
            requireConsumer($tags->{$method}($first->id, new TagWrite(description: $description))->id === $first->id, 'tag ' . $method . ' failed');
            $readback = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'tags', $first->id, ['context' => 'edit']);
            requireConsumer(($readback['description'] ?? null) === $description, 'tag ' . $method . ' description mismatch');
        }
        try {
            $subscriber->tags()->create(new TagWrite(name: 'Not allowed'));
            throw new RuntimeException('consumer: subscriber created tag');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'tag permission category');
        }
        try {
            $tags->get(999999999);
            throw new RuntimeException('consumer: missing tag succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'tag missing category');
        }
        try {
            $tags->create(new TagWrite());
            throw new RuntimeException('consumer: nameless tag accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'tag validation category');
        }
        requireConsumer($tags->delete($first->id)->record->id === $first->id, 'tag delete failed');
        $ids = array_values(array_diff($ids, [$first->id]));
        independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'tags', $first->id, expectedStatus: 404);
    } finally {
        foreach (array_reverse($ids) as $id) {
            $tags->delete($id);
        }
    }
}
