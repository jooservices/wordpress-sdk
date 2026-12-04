<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WordPressMediaCollectionFiltersTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC';

    public function testEveryAdvertisedMediaCollectionFilterMatchesIndependentRest(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $media = $site->media();
        $marker = 'sdkmediafilter' . bin2hex(random_bytes(5));
        $bytes = base64_decode(self::IMAGE, true);
        $parent = $site->posts()->create(new ContentWrite(title: $marker . ' parent', status: 'draft'));
        $ids = [];

        try {
            $first = $media->uploads()->uploadBytes(
                $bytes,
                $marker . '-alpha.png',
                'image/png',
                new MediaWrite(post: $parent->id, title: $marker . ' alpha'),
            );
            $ids[] = $first->id;
            $second = $media->uploads()->uploadBytes(
                $bytes,
                $marker . '-beta.png',
                'image/png',
                new MediaWrite(title: $marker . ' beta'),
            );
            $ids[] = $second->id;
            $author = $first->additional['author'] ?? null;
            $slug = $first->additional['slug'] ?? null;
            self::assertIsInt($author);
            self::assertIsString($slug);
            $cases = self::cases($marker, $first->id, $parent->id, $author, $slug);
            self::assertMatchesContract($fixture->version, array_keys($cases));

            foreach ($cases as $argument => $filter) {
                // The two requests must not rely on the order of media created in the same second.
                $query = array_merge([
                    'search' => $marker,
                    'context' => 'edit',
                    'per_page' => 100,
                    'orderby' => 'id',
                    'order' => 'desc',
                ], $filter);
                try {
                    $typed = $media->list($query);
                } catch (Throwable $error) {
                    throw new RuntimeException($argument . ': ' . $error->getMessage(), previous: $error);
                }
                $independent = IndependentVerifier::listFilteredResources(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    'media',
                    $query,
                );
                $typedIds = array_map(static fn($record): int => $record->id, $typed->items);
                $rawIds = [];
                foreach ($independent as $item) {
                    $id = $item['id'] ?? null;
                    self::assertIsInt($id, $argument);
                    $rawIds[] = $id;
                }
                self::assertSame($rawIds, $typedIds, $argument);
                self::assertSame($query, $typed->filters, $argument);
                self::assertExpectedMembership($argument, $typedIds, $first->id, $second->id);
            }

            self::assertSame($first->id, $media->page([
                'search' => $marker,
                'include' => [$first->id],
            ])->items[0]->id);
            self::assertSame($first->id, $media->list([
                'include' => [$first->id],
                '_fields' => 'title',
            ])->items[0]->id);
        } finally {
            foreach (array_reverse($ids) as $id) {
                $media->delete($id);
            }
            $site->posts()->delete($parent->id, force: true);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private static function cases(string $marker, int $firstId, int $parentId, int $author, string $slug): array
    {
        return [
            'after' => ['after' => '2000-01-01T00:00:00'],
            'author' => ['author' => [$author]],
            'author_exclude' => ['author_exclude' => [$author]],
            'before' => ['before' => '2100-01-01T00:00:00'],
            'context' => ['context' => 'embed'],
            'exclude' => ['exclude' => [$firstId]],
            'include' => ['include' => [$firstId]],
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
    }

    /** @param list<string> $covered */
    private static function assertMatchesContract(string $version, array $covered): void
    {
        $path = dirname(__DIR__, 2) . '/resources/wordpress/' . $version . '-rest-contract.json';
        $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        $routes = $manifest['routes'] ?? null;
        self::assertIsArray($routes);
        $route = $routes['/wp/v2/media'] ?? null;
        self::assertIsArray($route);
        $endpoints = $route['endpoints'] ?? null;
        self::assertIsArray($endpoints);
        $advertised = null;
        foreach ($endpoints as $endpoint) {
            if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['GET']) {
                $arguments = $endpoint['args'] ?? null;
                self::assertIsArray($arguments);
                $advertised = array_keys($arguments);
                break;
            }
        }
        self::assertIsArray($advertised);
        sort($advertised);
        sort($covered);
        self::assertSame($advertised, $covered, 'WordPress ' . $version . ' media GET');
    }

    /** @param list<int> $ids */
    private static function assertExpectedMembership(string $argument, array $ids, int $firstId, int $secondId): void
    {
        $expected = match ($argument) {
            'include', 'slug', 'parent' => [$firstId],
            'exclude', 'parent_exclude', 'offset' => [$secondId],
            'author_exclude' => [],
            default => null,
        };
        if ($expected !== null) {
            sort($ids);
            self::assertSame($expected, $ids, $argument);
        }
    }
}
