<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressPaginationTest extends TestCase
{
    public function testFilteredDraftPagesAndRawRenderedFieldsAgainstWordPress(): void
    {
        $client = TestWordPress::load()->client();
        $marker = 'sdk-page-' . bin2hex(random_bytes(5));
        $ids = [];

        try {
            foreach ([1, 2] as $number) {
                $created = $client->request('POST', 'wp/v2/posts', body: [
                    'title' => $marker,
                    'content' => '<!-- wp:paragraph --><p>Xin chào ' . $number . '</p><!-- /wp:paragraph -->',
                    'status' => 'draft',
                ]);
                self::assertIsArray($created->data);
                $id = $created->data['id'] ?? null;
                self::assertIsInt($id);
                $ids[] = $id;
            }

            $included = $client->request('GET', 'wp/v2/posts', [
                'include' => $ids,
                'context' => 'edit',
                'status' => 'draft',
            ]);
            self::assertIsArray($included->data);
            self::assertCount(2, $included->data);
            $includedIds = array_column($included->data, 'id');
            sort($includedIds);
            $expectedIds = $ids;
            sort($expectedIds);
            self::assertSame($expectedIds, $includedIds);

            $includedPages = iterator_to_array($client->paginator('wp/v2/posts', [
                'include' => $ids,
                'context' => 'edit',
                'status' => 'draft',
                'per_page' => 1,
            ])->pages());
            self::assertCount(2, $includedPages);
            self::assertSame($ids, $includedPages[0]->filters['include']);
            $paginatedIds = array_column(array_merge($includedPages[0]->items, $includedPages[1]->items), 'id');
            sort($paginatedIds);
            self::assertSame($expectedIds, $paginatedIds);

            $pages = iterator_to_array($client->paginator('wp/v2/posts', [
                'search' => $marker,
                'context' => 'edit',
                'status' => 'draft',
                'per_page' => 1,
            ])->pages());
            self::assertCount(2, $pages, json_encode(array_map(
                static fn($page): array => [$page->total, $page->totalPages, $page->nextPage],
                $pages,
            ), JSON_THROW_ON_ERROR));
            self::assertSame(2, $pages[0]->total);
            self::assertSame(2, $pages[0]->totalPages);
            self::assertSame(2, $pages[0]->nextPage);
            self::assertNull($pages[1]->nextPage);
            self::assertSame(1, $pages[1]->previousPage);

            $seen = [];
            foreach ($pages as $page) {
                self::assertCount(1, $page->items);
                $post = $page->items[0];
                self::assertIsInt($post['id'] ?? null);
                $seen[] = $post['id'];
                self::assertIsArray($post['content'] ?? null);
                $content = RawRenderedField::fromWordPress($post['content']);
                self::assertStringContainsString('<!-- wp:paragraph -->', (string) $content->raw);
                self::assertStringContainsString('Xin chào', (string) $content->rendered);
            }
            sort($ids);
            sort($seen);
            self::assertSame($ids, $seen);
        } finally {
            foreach ($ids as $id) {
                $client->request('DELETE', 'wp/v2/posts/' . $id, ['force' => true]);
            }
        }
    }

    public function testLiveValidationMissingRouteAndPermissionCategories(): void
    {
        $site = TestWordPress::load();
        $admin = $site->client();
        $anonymous = SiteClient::withDiscovery(
            new SiteConfig($site->url, true),
            ClientBuilder::create()->build(),
        );

        foreach (
            [
                [$admin, 'wp/v2/posts', ['per_page' => 101], 'wordpresssdk.validation.failed'],
                [$admin, 'wp/v2/no-such-route', [], 'wordpresssdk.route.unavailable'],
                [$anonymous, 'wp/v2/users/me', [], 'wordpresssdk.auth.unauthorized'],
            ] as [$client, $route, $query, $category]
        ) {
            try {
                $client->request('GET', $route, $query);
                self::fail('Expected a WordPress API error.');
            } catch (WordPressSdkException $error) {
                self::assertSame($category, $error->errorCode());
                self::assertSame($route, $error->getContext()['route']);
            }
        }
    }
}
