<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\DefinitionCollection;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\PostTypeDefinition;
use JOOservices\WordPressSdk\Dto\StatusDefinition;
use JOOservices\WordPressSdk\Dto\TaxonomyDefinition;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class DefinitionsClientTest extends TestCase
{
    public function testSixStockReadsKeepTypedFieldsAndExtensionData(): void
    {
        $taxonomy = ['slug' => 'sdk_genre', 'name' => 'Genres', 'description' => 'Books',
            'hierarchical' => true, 'rest_namespace' => 'sdk/v1', 'rest_base' => 'genres',
            'types' => ['sdk_book'], 'labels' => ['name' => 'Genres'],
            'capabilities' => ['manage_terms' => 'manage_categories'],
            'visibility' => ['show_ui' => true], 'plugin_field' => ['a' => 1]];
        $type = ['slug' => 'sdk_book', 'name' => 'Books', 'description' => 'Library',
            'hierarchical' => false, 'rest_namespace' => 'sdk/v1', 'rest_base' => 'library-items',
            'taxonomies' => ['sdk_genre'], 'labels' => ['name' => 'Books'],
            'capabilities' => ['edit_posts' => 'edit_posts'], 'supports' => ['title' => true],
            'has_archive' => false];
        $status = ['slug' => 'publish', 'name' => 'Published', 'public' => true,
            'private' => false, 'protected' => false, 'queryable' => true,
            'show_in_list' => true, 'date_floating' => false, 'plugin_flag' => 'value'];
        $http = new QueueClient([
            self::json(['sdk_genre' => $taxonomy]), self::json($taxonomy),
            self::json(['sdk_book' => $type]), self::json($type),
            self::json(['publish' => $status]), self::json($status),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);

        $taxonomyList = $site->taxonomies()->list(['context' => 'edit', 'type' => 'sdk_book']);
        self::assertInstanceOf(DefinitionCollection::class, $taxonomyList);
        self::assertSame(['sdk_genre'], array_keys($taxonomyList->items));
        self::assertInstanceOf(TaxonomyDefinition::class, $taxonomyList->items['sdk_genre']);
        self::assertSame(['a' => 1], $taxonomyList->items['sdk_genre']->additional['plugin_field']);
        self::assertSame(['sdk_book'], $site->taxonomies()->get('sdk_genre', 'edit')->types);

        $typeList = $site->postTypes()->list(['context' => 'edit']);
        self::assertInstanceOf(PostTypeDefinition::class, $typeList->items['sdk_book']);
        $book = $site->postTypes()->get('sdk_book');
        self::assertSame('library-items', $book->restBase);
        self::assertSame(false, $book->additional['has_archive']);

        $statusList = $site->statuses()->list(['context' => 'edit']);
        self::assertInstanceOf(StatusDefinition::class, $statusList->items['publish']);
        self::assertSame('value', $site->statuses()->get('publish')->additional['plugin_flag']);
        self::assertSame([
            '/wp-json/wp/v2/taxonomies', '/wp-json/wp/v2/taxonomies/sdk_genre',
            '/wp-json/wp/v2/types', '/wp-json/wp/v2/types/sdk_book',
            '/wp-json/wp/v2/statuses', '/wp-json/wp/v2/statuses/publish',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('context=edit&type=sdk_book', $http->requests[0]->getUri()->getQuery());
        self::assertSame('context=edit', $http->requests[1]->getUri()->getQuery());
        self::assertSame('context=view', $http->requests[3]->getUri()->getQuery());
        self::assertSame('context=edit', $http->requests[4]->getUri()->getQuery());
        self::assertSame('context=view', $http->requests[5]->getUri()->getQuery());
        self::assertSame(['GET', 'GET', 'GET', 'GET', 'GET', 'GET'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
    }

    public function testSparseDefinitionsAndEmptyCollectionRemainRepresentable(): void
    {
        self::assertSame([], DefinitionCollection::fromResponse(
            new ApiResponse(200, [], []),
            static fn(array $data, string $slug): TaxonomyDefinition => TaxonomyDefinition::fromWordPress($data, $slug)
        )->items);
        $taxonomy = TaxonomyDefinition::fromWordPress(['slug' => 'category']);
        self::assertNull($taxonomy->types);
        self::assertNull($taxonomy->labels);
        self::assertNull($taxonomy->hierarchical);
        $type = PostTypeDefinition::fromWordPress(['slug' => 'post']);
        self::assertNull($type->taxonomies);
        self::assertNull($type->supports);
        $status = StatusDefinition::fromWordPress(['slug' => 'publish']);
        self::assertNull($status->public);
        self::assertNull($status->dateFloating);
    }

    public function testInvalidDefinitionDataAndKeysFailBeforeUse(): void
    {
        $invalid = 'wordpresssdk.response.invalid';
        $this->assertError(static fn() => DefinitionFields::routeSlug('bad/key'), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => DefinitionFields::routeSlug(''), 'wordpresssdk.request.invalid');
        self::assertSame('sdk_genre', DefinitionFields::routeSlug('sdk_genre'));
        $this->assertError(static fn() => DefinitionFields::slug([], 'category'), $invalid);
        $this->assertError(static fn() => DefinitionFields::slug(['slug' => 'tag'], 'category'), $invalid);
        $this->assertError(static fn() => DefinitionFields::text(['name' => false], 'name'), $invalid);
        $this->assertError(static fn() => DefinitionFields::flag(['public' => 'yes'], 'public'), $invalid);
        $this->assertError(static fn() => DefinitionFields::map(['labels' => ['bad']], 'labels'), $invalid);
        $this->assertError(static fn() => DefinitionFields::map(['labels' => [2 => 'bad']], 'labels'), $invalid);
        $this->assertError(static fn() => DefinitionFields::additional([2 => 'bad'], []), $invalid);
        $this->assertError(static fn() => DefinitionFields::strings(['types' => ['post' => true]], 'types'), $invalid);
        $this->assertError(static fn() => DefinitionFields::strings(['types' => [1]], 'types'), $invalid);
        $this->assertError(static fn() => DefinitionFields::record(new ApiResponse(200, true, [])), $invalid);
        $this->assertError(static fn() => DefinitionCollection::fromResponse(
            new ApiResponse(200, [['slug' => 'x']], []),
            static fn(array $data, string $slug): TaxonomyDefinition => TaxonomyDefinition::fromWordPress($data, $slug)
        ), $invalid);
        $this->assertError(static fn() => DefinitionCollection::fromResponse(
            new ApiResponse(200, ['category' => false], []),
            static fn(array $data, string $slug): TaxonomyDefinition => TaxonomyDefinition::fromWordPress($data, $slug)
        ), $invalid);
        $this->assertError(static fn() => DefinitionCollection::fromResponse(
            new ApiResponse(200, ['category' => ['slug' => 'tag']], []),
            static fn(array $data, string $slug): TaxonomyDefinition => TaxonomyDefinition::fromWordPress($data, $slug)
        ), $invalid);
    }

    public function testSharedHttpErrorsForMissingForbiddenAndUnavailableDefinitions(): void
    {
        $http = new QueueClient([
            new Response(404, [], '{"code":"rest_no_route"}'),
            new Response(404, [], '{"code":"rest_invalid_param"}'),
            new Response(403, [], '{"code":"rest_forbidden_context"}'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertError(static fn() => $site->taxonomies()->get('hidden'), 'wordpresssdk.route.unavailable');
        $this->assertError(static fn() => $site->postTypes()->get('missing'), 'wordpresssdk.resource.missing');
        $this->assertError(static fn() => $site->statuses()->get('draft', 'edit'), 'wordpresssdk.auth.forbidden');
    }

    private static function json(mixed $data): Response
    {
        return new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR));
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
