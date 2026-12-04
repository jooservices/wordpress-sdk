<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\TaxonomyDefinition;
use JOOservices\WordPressSdk\Dto\TaxonomyRoute;
use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TaxonomyTermsClientTest extends TestCase
{
    public function testDiscoveredCustomRouteSupportsTypedTermOperations(): void
    {
        $http = new QueueClient([
            self::definition('sdk_genre', 'genres', true), self::options(),
            self::term(201, 5, 'sdk_genre'), self::termList(5, 'sdk_genre'),
            self::termList(5, 'sdk_genre'), self::term(200, 5, 'sdk_genre'),
            self::term(200, 5, 'sdk_genre'), self::term(200, 5, 'sdk_genre'),
            self::term(200, 5, 'sdk_genre'),
            new Response(200, [], '{"deleted":true,"previous":{"id":5,"taxonomy":"sdk_genre"}}'),
        ]);
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->taxonomy('sdk_genre');
        self::assertSame('sdk/v1/genres', $terms->route);
        self::assertSame('sdk_genre', $terms->taxonomy);
        self::assertTrue($terms->hierarchical);
        self::assertSame(5, $terms->create(new TermWrite(name: 'Fiction', parent: 2))->id);
        self::assertSame('sdk_genre', $terms->list(['search' => 'Fiction'])->items[0]->taxonomy);
        self::assertSame(5, $terms->page(['_fields' => ['name']], 1)->items[0]->id);
        self::assertSame('ok', $terms->get(5, 'edit', 'name')->additional['plugin_field']);
        self::assertSame(5, $terms->update(5, new TermWrite(description: 'New'))->id);
        self::assertSame(5, $terms->replace(5, new TermWrite(description: 'Other'))->id);
        self::assertSame(5, $terms->patch(5, new TermWrite(description: 'Latest'))->id);
        self::assertSame(5, $terms->delete(5)->record->id);
        self::assertSame([
            '/wp-json/wp/v2/taxonomies/sdk_genre', '/wp-json/sdk/v1/genres',
            '/wp-json/sdk/v1/genres', '/wp-json/sdk/v1/genres', '/wp-json/sdk/v1/genres',
            '/wp-json/sdk/v1/genres/5', '/wp-json/sdk/v1/genres/5', '/wp-json/sdk/v1/genres/5',
            '/wp-json/sdk/v1/genres/5', '/wp-json/sdk/v1/genres/5',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame(
            ['GET', 'OPTIONS', 'POST', 'GET', 'GET', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests)
        );
        self::assertSame('{"name":"Fiction","parent":2}', (string) $http->requests[2]->getBody());
        self::assertSame('context=edit&_fields=name%2Cid', $http->requests[5]->getUri()->getQuery());
        self::assertSame('force=1', $http->requests[9]->getUri()->getQuery());
    }

    public function testNonhierarchicalRouteRejectsParentAndSupportsOffset(): void
    {
        $http = new QueueClient([
            self::definition('sdk_label', 'labels', false), self::options(),
            self::term(201, 7, 'sdk_label'), self::termList(7, 'sdk_label'),
        ]);
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->taxonomy('sdk_label');
        self::assertFalse($terms->hierarchical);
        $this->assertError(
            static fn() => $terms->create(new TermWrite(name: 'No', parent: 1)),
            'wordpresssdk.request.invalid'
        );
        $this->assertError(
            static fn() => $terms->create(new TermWrite(additional: ['parent' => 1])),
            'wordpresssdk.request.invalid'
        );
        self::assertSame(7, $terms->create(new TermWrite(name: 'Yes'))->id);
        $page = $terms->list(['offset' => 1]);
        self::assertSame(7, $page->items[0]->id);
        self::assertNull($page->nextPage);
        self::assertSame('offset=1', $http->requests[3]->getUri()->getQuery());
    }

    public function testUnavailableAndMalformedDiscoveryStayDistinct(): void
    {
        $this->assertError(static fn() => TaxonomyRoute::fromDefinition(
            TaxonomyDefinition::fromWordPress(['slug' => 'sdk_genre'])
        ), 'wordpresssdk.discovery.invalid');
        $this->assertError(static fn() => TaxonomyRoute::fromDefinition(
            TaxonomyDefinition::fromWordPress(['slug' => 'sdk_genre', 'rest_namespace' => '../bad',
            'rest_base' => 'genres',
            'hierarchical' => true])
        ), 'wordpresssdk.discovery.invalid');
        $http = new QueueClient([self::definition('sdk_genre', 'genres', true), new Response(200, [], '[]')]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $this->assertError(static fn() => $site->taxonomy('sdk_genre'), 'wordpresssdk.route.unavailable');
        $this->assertError(static fn() => $site->taxonomy('bad/key'), 'wordpresssdk.request.invalid');
    }

    public function testInvalidIdsBodyAndResponseTaxonomyFailLocally(): void
    {
        $http = new QueueClient([
            self::definition('sdk_genre', 'genres', true), self::options(),
            self::term(200, 5, 'wrong'),
        ]);
        $terms = (new SiteClient(new SiteConfig('https://example.test'), $http))->taxonomy('sdk_genre');
        $this->assertError(static fn() => $terms->get(0), 'wordpresssdk.request.invalid');
        $this->assertError(static fn() => $terms->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertError(
            static fn() => $terms->update(5, new TermWrite(additional: ['id' => 6])),
            'wordpresssdk.request.invalid'
        );
        $this->assertError(static fn() => $terms->get(5), 'wordpresssdk.response.invalid');
    }

    private static function definition(string $slug, string $base, bool $hierarchical): Response
    {
        return self::json(['slug' => $slug, 'rest_namespace' => 'sdk/v1',
            'rest_base' => $base, 'hierarchical' => $hierarchical]);
    }

    private static function options(): Response
    {
        return new Response(200, [], '{"methods":["GET","POST"],"schema":{}}');
    }

    private static function term(int $status, int $id, string $taxonomy): Response
    {
        return new Response($status, [], json_encode(
            ['id' => $id, 'taxonomy' => $taxonomy, 'plugin_field' => 'ok'],
            JSON_THROW_ON_ERROR,
        ));
    }

    private static function termList(int $id, string $taxonomy): Response
    {
        return new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], json_encode(
            [['id' => $id, 'taxonomy' => $taxonomy]],
            JSON_THROW_ON_ERROR,
        ));
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): Response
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
