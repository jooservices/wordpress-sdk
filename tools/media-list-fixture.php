<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\SiteClient;

/**
 * Compare every advertised media collection filter with an independent REST call.
 * @param list<int> $mediaIds
 */
function verifyMediaCollectionFilters(
    SiteClient $admin,
    string $siteUrl,
    string $password,
    string $image,
    int $parentId,
    array &$mediaIds,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/media')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'media GET OPTIONS missing');
    $advertised = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $advertised = $endpoint['args'] ?? null;
            break;
        }
    }
    requireConsumer(is_array($advertised), 'media GET arguments missing');
    $media = $admin->media();
    $marker = 'sdkmediafilter' . bin2hex(random_bytes(5));
    $first = $media->uploads()->uploadBytes(
        $image, $marker . '-alpha.png', 'image/png', new MediaWrite(post: $parentId, title: $marker . ' alpha'),
    );
    $mediaIds[] = $first->id;
    $second = $media->uploads()->uploadBytes(
        $image, $marker . '-beta.png', 'image/png', new MediaWrite(title: $marker . ' beta'),
    );
    $mediaIds[] = $second->id;
    $author = $first->additional['author'] ?? null;
    $slug = $first->additional['slug'] ?? null;
    requireConsumer(is_int($author) && is_string($slug), 'media GET fixture author/slug missing');
    $cases = [
        'after' => ['after' => '2000-01-01T00:00:00'],
        'author' => ['author' => [$author]],
        'author_exclude' => ['author_exclude' => [$author]],
        'before' => ['before' => '2100-01-01T00:00:00'],
        'context' => ['context' => 'embed'],
        'exclude' => ['exclude' => [$first->id]],
        'include' => ['include' => [$first->id]],
        'media_type' => ['media_type' => ['image']],
        'mime_type' => ['mime_type' => ['image/png']],
        'modified_after' => ['modified_after' => '2000-01-01T00:00:00'],
        'modified_before' => ['modified_before' => '2100-01-01T00:00:00'],
        'offset' => ['offset' => 1, 'orderby' => 'id', 'order' => 'asc'],
        'order' => ['order' => 'asc', 'orderby' => 'id'],
        'orderby' => ['orderby' => 'title'],
        'page' => ['page' => 1, 'per_page' => 1],
        'parent' => ['parent' => [$parentId]],
        'parent_exclude' => ['parent_exclude' => [$parentId]],
        'per_page' => ['per_page' => 1],
        'search' => ['search' => $marker],
        'search_columns' => ['search_columns' => ['post_title']],
        'search_semantics' => ['search_semantics' => 'exact'],
        'slug' => ['slug' => [$slug]],
        'status' => ['status' => ['inherit']],
    ];
    $covered = array_keys($cases);
    $names = array_keys($advertised);
    sort($covered);
    sort($names);
    requireConsumer($covered === $names, 'media GET advertised argument coverage mismatch');
    foreach ($cases as $argument => $filter) {
        $query = array_merge([
            'search' => $marker, 'context' => 'edit', 'per_page' => 100,
            'orderby' => 'id', 'order' => 'desc',
        ], $filter);
        $typed = $media->list($query);
        $independent = independentContentRead(
            $siteUrl, 'joowp13_admin', $password, 'media', query: $query,
        );
        $typedIds = array_map(static fn($item): int => $item->id, $typed->items);
        $rawIds = array_map(static fn($item): int => $item['id'], $independent);
        requireConsumer($typedIds === $rawIds, 'media GET ' . $argument . ' differs from REST');
        requireConsumer($typed->filters === $query, 'media GET ' . $argument . ' lost filters');
        $expected = match ($argument) {
            'include', 'slug', 'parent' => [$first->id],
            'exclude', 'parent_exclude', 'offset' => [$second->id],
            'author_exclude' => [],
            default => null,
        };
        if ($expected !== null) {
            sort($typedIds);
            requireConsumer($typedIds === $expected, 'media GET ' . $argument . ' wrong membership');
        }
    }
    foreach ([$first->id, $second->id] as $id) {
        $media->delete($id);
        $mediaIds = array_values(array_diff($mediaIds, [$id]));
    }
}
