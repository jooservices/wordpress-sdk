<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\BlockDirectoryRecord;
use JOOservices\WordPressSdk\Dto\BlockPatternCategoryRecord;
use JOOservices\WordPressSdk\Dto\DirectoryBlockPatternRecord;
use JOOservices\WordPressSdk\Dto\RegisteredBlockPatternRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class BlockDiscoveryClientTest extends TestCase
{
    public function testFourRoutesMapEveryKnownFieldAndPreserveMarkupAndExtensions(): void
    {
        $category = [
            'name' => 'featured', 'label' => 'Featured', 'description' => 'Useful patterns',
            'extension' => ['rank' => 1],
        ];
        $registered = [
            'name' => 'core/hero', 'title' => 'Hero',
            'content' => '<!-- wp:paragraph --><p><strong>Keep format</strong></p><!-- /wp:paragraph -->',
            'description' => 'Intro', 'viewport_width' => 640.5, 'inserter' => true,
            'categories' => ['featured'], 'keywords' => ['intro'],
            'block_types' => ['core/paragraph'], 'post_types' => ['post'],
            'template_types' => ['single'], 'source' => 'core', 'extension' => ['future' => true],
        ];
        $directory = [
            'id' => 17, 'title' => 'Remote Hero',
            'content' => '<!-- wp:heading --><h2>Remote</h2><!-- /wp:heading -->',
            'description' => 'Remote pattern', 'categories' => ['featured'],
            'keywords' => ['hero'], 'viewport_width' => 800,
            'block_types' => ['core/heading'], 'extension' => ['origin' => 'fixture'],
        ];
        $block = [
            'name' => 'fixture/card', 'title' => 'Card', 'description' => 'Card block',
            'id' => 'fixture-card', 'rating' => 4.5, 'rating_count' => 8,
            'active_installs' => 100, 'author_block_rating' => 4,
            'author_block_count' => 2, 'author' => 'Fixture', 'icon' => 'block-default',
            'last_updated' => '2026-01-01T00:00:00', 'humanized_updated' => '1 week ago',
            'extension' => ['verified' => true],
        ];
        $http = new QueueClient([
            new Response(200, [], json_encode([$category], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([$registered], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([$directory], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([$block], JSON_THROW_ON_ERROR)),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $categories = $site->blockPatterns()->categories();
        $registeredItems = $site->blockPatterns()->registered();
        $directoryItems = $site->blockPatterns()->directory([
            'category' => 4, 'keyword' => 6, 'context' => 'view', 'offset' => 0,
            'order' => 'asc', 'orderby' => 'title', 'page' => 2, 'per_page' => 5,
            'search' => 'hero', 'slug' => ['core/hero'],
        ]);
        $blocks = $site->blockDirectory()->search('card', [
            'context' => 'view', 'page' => 2, 'per_page' => 3,
        ]);

        self::assertCount(1, $categories);
        self::assertInstanceOf(BlockPatternCategoryRecord::class, $categories[0]);
        self::assertSame('featured', $categories[0]->name);
        self::assertSame('Featured', $categories[0]->label);
        self::assertSame('Useful patterns', $categories[0]->description);
        self::assertSame(['extension' => ['rank' => 1]], $categories[0]->additional);

        self::assertCount(1, $registeredItems);
        self::assertInstanceOf(RegisteredBlockPatternRecord::class, $registeredItems[0]);
        self::assertSame('core/hero', $registeredItems[0]->name);
        self::assertSame('Hero', $registeredItems[0]->title);
        self::assertSame($registered['content'], $registeredItems[0]->content);
        self::assertSame('Intro', $registeredItems[0]->description);
        self::assertSame(640.5, $registeredItems[0]->viewportWidth);
        self::assertTrue($registeredItems[0]->inserter);
        self::assertSame(['featured'], $registeredItems[0]->categories);
        self::assertSame(['intro'], $registeredItems[0]->keywords);
        self::assertSame(['core/paragraph'], $registeredItems[0]->blockTypes);
        self::assertSame(['post'], $registeredItems[0]->postTypes);
        self::assertSame(['single'], $registeredItems[0]->templateTypes);
        self::assertSame('core', $registeredItems[0]->source);
        self::assertSame(['extension' => ['future' => true]], $registeredItems[0]->additional);

        self::assertCount(1, $directoryItems);
        self::assertInstanceOf(DirectoryBlockPatternRecord::class, $directoryItems[0]);
        self::assertSame(17, $directoryItems[0]->id);
        self::assertSame('Remote Hero', $directoryItems[0]->title);
        self::assertSame($directory['content'], $directoryItems[0]->content);
        self::assertSame('Remote pattern', $directoryItems[0]->description);
        self::assertSame(['featured'], $directoryItems[0]->categories);
        self::assertSame(['hero'], $directoryItems[0]->keywords);
        self::assertSame(800, $directoryItems[0]->viewportWidth);
        self::assertSame(['core/heading'], $directoryItems[0]->blockTypes);
        self::assertSame(['extension' => ['origin' => 'fixture']], $directoryItems[0]->additional);

        self::assertCount(1, $blocks);
        self::assertInstanceOf(BlockDirectoryRecord::class, $blocks[0]);
        self::assertSame('fixture/card', $blocks[0]->name);
        self::assertSame('Card', $blocks[0]->title);
        self::assertSame('Card block', $blocks[0]->description);
        self::assertSame('fixture-card', $blocks[0]->id);
        self::assertSame(4.5, $blocks[0]->rating);
        self::assertSame(8, $blocks[0]->ratingCount);
        self::assertSame(100, $blocks[0]->activeInstalls);
        self::assertSame(4, $blocks[0]->authorBlockRating);
        self::assertSame(2, $blocks[0]->authorBlockCount);
        self::assertSame('Fixture', $blocks[0]->author);
        self::assertSame('block-default', $blocks[0]->icon);
        self::assertSame('2026-01-01T00:00:00', $blocks[0]->lastUpdated);
        self::assertSame('1 week ago', $blocks[0]->humanizedUpdated);
        self::assertSame(['extension' => ['verified' => true]], $blocks[0]->additional);

        self::assertSame('/wp-json/wp/v2/block-patterns/categories', $http->requests[0]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/block-patterns/patterns', $http->requests[1]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/pattern-directory/patterns', $http->requests[2]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/block-directory/search', $http->requests[3]->getUri()->getPath());
        $patternQuery = $http->requests[2]->getUri()->getQuery();
        foreach (
            [
                'category=4', 'keyword=6', 'context=view', 'offset=0', 'order=asc', 'orderby=title',
                'page=2', 'per_page=5', 'search=hero', 'slug%5B0%5D=core%2Fhero',
            ] as $fragment
        ) {
            self::assertStringContainsString($fragment, $patternQuery);
        }
        self::assertSame('context=view&page=2&per_page=3&term=card', $http->requests[3]->getUri()->getQuery());
    }

    public function testSparseRecordsAndInvalidFieldTypes(): void
    {
        $category = BlockPatternCategoryRecord::fromWordPress(['future' => true]);
        self::assertNull($category->name);
        self::assertNull($category->label);
        self::assertSame(['future' => true], $category->additional);
        $registered = RegisteredBlockPatternRecord::fromWordPress(['name' => 'core/hero']);
        self::assertNull($registered->content);
        self::assertNull($registered->viewportWidth);
        self::assertNull($registered->inserter);
        self::assertNull($registered->categories);
        $directory = DirectoryBlockPatternRecord::fromWordPress(['title' => 'Only title']);
        self::assertNull($directory->id);
        self::assertNull($directory->blockTypes);
        $block = BlockDirectoryRecord::fromWordPress(['title' => 'Only title']);
        self::assertNull($block->name);
        self::assertNull($block->rating);
        self::assertNull($block->ratingCount);
        $this->assertError(
            static fn() => BlockPatternCategoryRecord::fromWordPress(['name' => 8]),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => RegisteredBlockPatternRecord::fromWordPress(['categories' => ['wrong' => 'shape']]),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => RegisteredBlockPatternRecord::fromWordPress(['inserter' => 1]),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => RegisteredBlockPatternRecord::fromWordPress(['viewport_width' => 'wide']),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => DirectoryBlockPatternRecord::fromWordPress(['id' => '17']),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => BlockDirectoryRecord::fromWordPress(['rating' => 'excellent']),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => BlockDirectoryRecord::fromWordPress(['rating_count' => 2.5]),
            'wordpresssdk.response.invalid',
        );
        $this->assertError(
            static fn() => BlockDirectoryRecord::fromWordPress([0 => 'invalid-key']),
            'wordpresssdk.response.invalid',
        );
    }

    public function testCollectionShapesEmptyTermAndWordPressErrors(): void
    {
        foreach (['null', '{"not":"a list"}', '[false]', '[["not-an-object"]]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $this->assertError(
                static fn() => $site->blockPatterns()->registered(),
                'wordpresssdk.response.invalid',
            );
        }
        $http = new QueueClient([
            new Response(200, [], '[]'), new Response(200, [], '[]'),
            new Response(200, [], '[]'), new Response(200, [], '[]'),
        ]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        self::assertSame([], $site->blockPatterns()->categories());
        self::assertSame([], $site->blockPatterns()->registered());
        self::assertSame([], $site->blockPatterns()->directory());
        self::assertSame([], $site->blockDirectory()->search('missing'));
        $this->assertError(
            static fn() => $site->blockDirectory()->search(''),
            'wordpresssdk.request.invalid',
        );
        foreach (
            [
                401 => 'wordpresssdk.auth.unauthorized',
                403 => 'wordpresssdk.auth.forbidden',
                500 => 'wordpresssdk.server.failed',
            ] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_cannot_view","message":"private-canary"}',
            ));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $this->assertError(static fn() => $site->blockPatterns()->directory(), $code);
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('private-canary', $error->getMessage());
        }
    }
}
