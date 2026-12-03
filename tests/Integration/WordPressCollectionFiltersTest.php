<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WordPressCollectionFiltersTest extends TestCase
{
    public function testEveryAdvertisedPostAndPageCollectionArgumentMatchesIndependentRest(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $marker = 'sdkcollection' . bin2hex(random_bytes(5));
        $tagId = null;

        try {
            $tagResponse = $site->request('POST', 'wp/v2/tags', body: ['name' => $marker]);
            self::assertIsArray($tagResponse->data);
            $tagId = $tagResponse->data['id'] ?? null;
            self::assertIsInt($tagId);

            foreach (['posts', 'pages'] as $resource) {
                $ids = [];
                try {
                    $first = $site->{$resource}()->create(new ContentWrite(
                        title: $marker . ' alpha',
                        content: 'First searchable body',
                        status: 'publish',
                        slug: $marker . '-alpha',
                        additional: $resource === 'posts'
                            ? ['sticky' => true, 'tags' => [$tagId]] : ['menu_order' => 0],
                    ));
                    $ids[] = $first->id;
                    $second = $site->{$resource}()->create(new ContentWrite(
                        title: $marker . ' beta',
                        content: 'Second searchable body',
                        status: 'publish',
                        slug: $marker . '-beta',
                        additional: $resource === 'posts'
                            ? ['sticky' => false] : ['menu_order' => 5, 'parent' => $first->id],
                    ));
                    $ids[] = $second->id;

                    $authorId = $first->additional['author'] ?? null;
                    self::assertIsInt($authorId);
                    self::assertIsString($first->slug);
                    $cases = $this->commonCases($marker, $first->id, $authorId, $first->slug);
                    if ($resource === 'posts') {
                        $categories = $first->additional['categories'] ?? null;
                        self::assertIsArray($categories);
                        $categoryId = $categories[0] ?? null;
                        self::assertIsInt($categoryId);
                        $cases += self::postCases($categoryId, $tagId);
                    } else {
                        $cases += self::pageCases($first->id);
                    }

                    $this->assertCasesMatchVersionedContracts($resource, $cases);
                    if ($resource === 'posts') {
                        $cases += self::postTaxonomyObjectCases($categoryId, $tagId);
                    }
                    foreach ($cases as $argument => $filter) {
                        $query = array_merge(['search' => $marker, 'context' => 'edit', 'per_page' => 100], $filter);
                        try {
                            $typed = $site->{$resource}()->list($query);
                        } catch (Throwable $error) {
                            throw new RuntimeException(
                                $resource . ' ' . $argument . ': ' . $error->getMessage(),
                                previous: $error,
                            );
                        }
                        $independent = IndependentVerifier::listFilteredResources(
                            $fixture->url,
                            $fixture->user,
                            $fixture->password,
                            $resource,
                            $query,
                        );
                        $typedIds = array_map(static fn($record): int => $record->id, $typed->items);
                        $rawIds = [];
                        foreach ($independent as $item) {
                            $rawId = $item['id'] ?? null;
                            self::assertIsInt($rawId, $resource . ' ' . $argument);
                            $rawIds[] = $rawId;
                        }
                        self::assertSame($rawIds, $typedIds, $resource . ' ' . $argument);
                        self::assertSame($query, $typed->filters, $resource . ' ' . $argument);
                        $this->assertExpectedMembership($resource, $argument, $typedIds, $first->id, $second->id);
                    }
                } finally {
                    foreach (array_reverse($ids) as $id) {
                        $site->{$resource}()->delete($id, force: true);
                    }
                }
            }
        } finally {
            if (is_int($tagId)) {
                $site->request('DELETE', 'wp/v2/tags/' . $tagId, ['force' => true]);
            }
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function commonCases(string $marker, int $firstId, int $authorId, string $slug): array
    {
        return [
            'after' => ['after' => '2000-01-01T00:00:00'],
            'author' => ['author' => [$authorId]],
            'author_exclude' => ['author_exclude' => [$authorId]],
            'before' => ['before' => '2100-01-01T00:00:00'],
            'context' => ['context' => 'embed'],
            'exclude' => ['exclude' => [$firstId]],
            'include' => ['include' => [$firstId]],
            'modified_after' => ['modified_after' => '2000-01-01T00:00:00'],
            'modified_before' => ['modified_before' => '2100-01-01T00:00:00'],
            'offset' => ['offset' => 1, 'orderby' => 'id', 'order' => 'asc'],
            'order' => ['order' => 'asc', 'orderby' => 'id'],
            'orderby' => ['orderby' => 'title'],
            'page' => ['page' => 1, 'per_page' => 1],
            'per_page' => ['per_page' => 1],
            'search' => ['search' => $marker],
            'search_columns' => ['search_columns' => ['post_title']],
            'search_semantics' => ['search_semantics' => 'exact'],
            'slug' => ['slug' => [$slug]],
            'status' => ['status' => ['publish']],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function postCases(int $categoryId, int $tagId): array
    {
        return [
            'categories' => ['categories' => [$categoryId]],
            'categories_exclude' => ['categories_exclude' => [$categoryId]],
            'format' => ['format' => ['standard']],
            'ignore_sticky' => ['ignore_sticky' => true],
            'sticky' => ['sticky' => true],
            'tags' => ['tags' => [$tagId]],
            'tags_exclude' => ['tags_exclude' => [$tagId]],
            'tax_relation' => ['tax_relation' => 'AND', 'categories' => [$categoryId], 'tags' => [$tagId]],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function pageCases(int $parentId): array
    {
        return [
            'menu_order' => ['menu_order' => 5],
            'parent' => ['parent' => [$parentId]],
            'parent_exclude' => ['parent_exclude' => [$parentId]],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function postTaxonomyObjectCases(int $categoryId, int $tagId): array
    {
        return [
            'categories.object' => ['categories' => [
                'terms' => [$categoryId], 'operator' => 'AND', 'include_children' => true,
            ]],
            'categories_exclude.object' => ['categories_exclude' => [
                'terms' => [$categoryId], 'include_children' => true,
            ]],
            'tags.object' => ['tags' => ['terms' => [$tagId], 'operator' => 'AND']],
            'tags_exclude.object' => ['tags_exclude' => ['terms' => [$tagId]]],
        ];
    }

    /** @param array<string, array<string, mixed>> $cases */
    private function assertCasesMatchVersionedContracts(string $resource, array $cases): void
    {
        foreach (['7.1.5', '7.0.9', '6.9.12'] as $version) {
            $path = __DIR__ . '/../../resources/wordpress/' . $version . '-rest-contract.json';
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest);
            $routes = $manifest['routes'] ?? null;
            self::assertIsArray($routes);
            $route = $routes['/wp/v2/' . $resource] ?? null;
            self::assertIsArray($route);
            $endpoints = $route['endpoints'] ?? null;
            self::assertIsArray($endpoints);
            $get = null;
            foreach ($endpoints as $endpoint) {
                if (!is_array($endpoint)) {
                    continue;
                }
                $methods = $endpoint['methods'] ?? null;
                if (is_array($methods) && in_array('GET', $methods, true)) {
                    $get = $endpoint;
                    break;
                }
            }
            self::assertIsArray($get);
            $arguments = $get['args'] ?? null;
            self::assertIsArray($arguments);
            $advertised = array_keys($arguments);
            $covered = array_keys($cases);
            sort($advertised);
            sort($covered);
            self::assertSame($advertised, $covered, $resource . ' WordPress ' . $version);
        }
    }

    /** @param list<int> $ids */
    private function assertExpectedMembership(
        string $resource,
        string $argument,
        array $ids,
        int $firstId,
        int $secondId,
    ): void {
        $expected = match ($argument) {
            'include', 'slug' => [$firstId],
            'exclude' => [$secondId],
            'author_exclude' => [],
            'offset' => [$secondId],
            'sticky', 'tags', 'tags.object', 'tax_relation' => $resource === 'posts' ? [$firstId] : null,
            'categories.object' => $resource === 'posts' ? [$firstId, $secondId] : null,
            'tags_exclude', 'tags_exclude.object' => $resource === 'posts' ? [$secondId] : null,
            'parent', 'menu_order' => $resource === 'pages' ? [$secondId] : null,
            'parent_exclude' => $resource === 'pages' ? [$firstId] : null,
            default => null,
        };
        if ($expected !== null) {
            sort($expected);
            sort($ids);
            self::assertSame($expected, $ids, $resource . ' ' . $argument);
        }
    }
}
