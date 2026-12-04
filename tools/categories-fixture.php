<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed-package consumer flow for the stock category REST family. */
function verifyCategoryResources(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    int $postId,
): void {
    $categories = $admin->categories();
    $ids = [];
    try {
        $suffix = bin2hex(random_bytes(4));
        $parent = $categories->create(new TermWrite(name: 'JOOWP-122 parent ' . $suffix));
        $ids[] = $parent->id;
        requireConsumer($parent->taxonomy === 'category', 'category taxonomy mismatch');
        $child = $categories->create(new TermWrite(
            name: 'JOOWP-122 child ' . $suffix,
            description: 'A <strong>formatted</strong> description',
            slug: 'joowp-122-child-' . $suffix,
            parent: $parent->id,
            meta: [],
        ));
        $ids[] = $child->id;
        requireConsumer($child->parent === $parent->id, 'category hierarchy not persisted');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'categories', $child->id, ['context' => 'edit']);
        requireConsumer(
            ($raw['parent'] ?? null) === $parent->id
            && ($raw['slug'] ?? null) === 'joowp-122-child-' . $suffix
            && str_contains($raw['description'] ?? '', '<strong>formatted</strong>'),
            'independent category creation mismatch',
        );
        requireConsumer($categories->get($child->id, 'edit')->id === $child->id, 'category GET failed');
        requireConsumer($categories->get($child->id, 'edit', 'name')->id === $child->id, 'category projection failed');

        $collectionOptions = json_decode($admin->request('OPTIONS', 'wp/v2/categories')->body, true, 512, JSON_THROW_ON_ERROR);
        $itemOptions = json_decode($admin->request('OPTIONS', 'wp/v2/categories/' . $child->id)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($collectionOptions) && is_array($itemOptions), 'category OPTIONS invalid');
        $expected = ['context', 'exclude', 'hide_empty', 'include', 'order', 'orderby', 'page', 'parent', 'per_page', 'post', 'search', 'slug'];
        $getArgs = $collectionOptions['endpoints'][0]['args'] ?? null;
        requireConsumer(is_array($getArgs), 'category GET OPTIONS missing');
        $advertised = array_keys($getArgs);
        sort($advertised);
        sort($expected);
        requireConsumer($advertised === $expected, 'category collection argument drift');
        $filters = [
            'context' => 'edit', 'exclude' => [$parent->id], 'hide_empty' => false,
            'include' => [$child->id], 'order' => 'desc', 'orderby' => 'id',
            'page' => 1, 'parent' => $parent->id, 'per_page' => 1,
            'post' => $postId, 'search' => $suffix, 'slug' => [$child->slug],
        ];
        foreach ($filters as $name => $value) {
            $query = [$name => $value];
            $typed = $categories->list($query);
            $independent = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'categories', query: $query);
            requireConsumer(array_map(static fn($term): int => $term->id, $typed->items) === array_column($independent, 'id'), 'category filter ' . $name . ' mismatch');
        }
        requireConsumer($categories->page(['parent' => $parent->id, 'per_page' => 1], 1)->items[0]->id === $child->id, 'category paginator failed');
        $itemGetArgs = $itemOptions['endpoints'][0]['args'] ?? null;
        requireConsumer(is_array($itemGetArgs), 'category item GET arguments missing');
        $itemGetNames = array_keys($itemGetArgs);
        sort($itemGetNames);
        requireConsumer($itemGetNames === ['context', 'id'], 'category item GET arguments drift');
        $itemWriteExpected = ['description', 'id', 'meta', 'name', 'parent', 'slug'];
        foreach (['POST', 'PUT', 'PATCH'] as $method) {
            $endpoint = null;
            foreach ($itemOptions['endpoints'] as $candidate) {
                if (in_array($method, $candidate['methods'] ?? [], true)) {
                    $endpoint = $candidate;
                    break;
                }
            }
            requireConsumer(is_array($endpoint), 'category ' . $method . ' OPTIONS missing');
            $args = array_keys($endpoint['args'] ?? []);
            sort($args);
            requireConsumer($args === $itemWriteExpected, 'category item write argument drift');
        }
        $deleteArgs = null;
        foreach ($itemOptions['endpoints'] as $candidate) {
            if (in_array('DELETE', $candidate['methods'] ?? [], true)) {
                $deleteArgs = array_keys($candidate['args'] ?? []);
            }
        }
        requireConsumer(is_array($deleteArgs), 'category delete OPTIONS missing');
        sort($deleteArgs);
        requireConsumer($deleteArgs === ['force', 'id'], 'category delete arguments drift');
        $createArgs = null;
        foreach ($collectionOptions['endpoints'] as $endpoint) {
            if (in_array('POST', $endpoint['methods'] ?? [], true)) {
                $createArgs = array_keys($endpoint['args'] ?? []);
            }
        }
        requireConsumer(is_array($createArgs), 'category create OPTIONS missing');
        sort($createArgs);
        requireConsumer($createArgs === ['description', 'meta', 'name', 'parent', 'slug'], 'category create argument drift');
        requireConsumer($categories->update($child->id, new TermWrite(additional: ['id' => $child->id]))->id === $child->id, 'category item ID body failed');

        foreach (['update', 'replace', 'patch'] as $method) {
            $description = 'JOOWP-122 ' . $method . ' <em>formatted</em>';
            requireConsumer($categories->{$method}($child->id, new TermWrite(description: $description))->id === $child->id, 'category ' . $method . ' failed');
            $readback = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'categories', $child->id, ['context' => 'edit']);
            requireConsumer(
                ($readback['description'] ?? null) === $description,
                'category ' . $method . ' description mismatch',
            );
        }
        try {
            $subscriber->categories()->create(new TermWrite(name: 'Not allowed'));
            throw new RuntimeException('consumer: subscriber created category');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'category permission category');
        }
        try {
            $categories->get(999999999);
            throw new RuntimeException('consumer: missing category succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'category missing category');
        }
        try {
            $categories->create(new TermWrite(name: 'Bad', parent: 999999999));
            throw new RuntimeException('consumer: invalid parent accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'category validation category');
        }
        requireConsumer($categories->delete($child->id)->record->id === $child->id, 'category child delete failed');
        $ids = array_values(array_diff($ids, [$child->id]));
        independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'categories', $child->id, expectedStatus: 404);
    } finally {
        foreach (array_reverse($ids) as $id) {
            $categories->delete($id);
        }
    }
}
