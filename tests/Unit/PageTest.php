<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testHeaderAndLinkMetadataPreservesFilters(): void
    {
        $response = new ApiResponse(200, [['id' => 1]], [
            'X-WP-Total' => ['3'],
            'X-WP-TotalPages' => ['3'],
            'Link' => ['<https://example.test/wp-json/wp/v2/posts?page=2&search=hello>; rel="next"'],
        ]);
        $page = Page::fromResponse($response, 1, ['search' => 'hello']);

        self::assertSame([['id' => 1]], $page->items);
        self::assertSame(1, $page->number);
        self::assertSame(3, $page->total);
        self::assertSame(3, $page->totalPages);
        self::assertSame(2, $page->nextPage);
        self::assertNull($page->previousPage);
        self::assertSame(['search' => 'hello'], $page->filters);
    }

    public function testHeaderOnlyAndLinkOnlyPagination(): void
    {
        $header = Page::fromResponse(
            new ApiResponse(200, [], ['X-WP-TotalPages' => ['2']]),
            1,
            [],
        );
        self::assertSame(2, $header->nextPage);
        self::assertNull($header->total);

        $link = Page::fromResponse(new ApiResponse(200, [], [
            'Link' => [
                '<https://example.test/?rest_route=/wp/v2/posts&page=3>; rel="prev", '
                . '<https://example.test/?rest_route=/wp/v2/posts&page=5>; rel="next"',
            ],
        ]), 4, []);
        self::assertSame(3, $link->previousPage);
        self::assertSame(5, $link->nextPage);
        self::assertNull($link->totalPages);

        $empty = Page::fromResponse(new ApiResponse(200, [], ['X-WP-TotalPages' => ['0']]), 1, []);
        self::assertNull($empty->nextPage);
    }

    public function testOffsetWindowIgnoresPageLinksButPreservesTotals(): void
    {
        $response = new ApiResponse(200, [['id' => 2]], [
            'X-WP-Total' => ['2'],
            'X-WP-TotalPages' => ['1'],
            'Link' => ['<https://example.test/wp-json/wp/v2/tags?offset=0&page=1>; rel="prev"'],
        ]);
        $page = Page::fromOffsetResponse($response, ['offset' => 1]);
        self::assertSame([['id' => 2]], $page->items);
        self::assertSame(1, $page->number);
        self::assertSame(2, $page->total);
        self::assertSame(1, $page->totalPages);
        self::assertNull($page->nextPage);
        self::assertNull($page->previousPage);
        self::assertSame(['offset' => 1], $page->filters);
    }

    public function testMalformedCollectionAndMetadataAreRejected(): void
    {
        foreach (
            [
                new ApiResponse(200, 'text', []),
                new ApiResponse(200, ['id' => 1], []),
                new ApiResponse(200, ['bad'], []),
                new ApiResponse(200, [], ['X-WP-Total' => ['bad']]),
                new ApiResponse(200, [], ['X-WP-TotalPages' => ['999999999999999999999']]),
                new ApiResponse(200, [['id' => 1]], ['X-WP-TotalPages' => ['0']]),
                new ApiResponse(200, [], ['X-WP-TotalPages' => ['1'], 'Link' => [
                    '<https://example.test/?page=2>; rel="next"',
                ]]),
                new ApiResponse(200, [], ['Link' => ['<https://example.test/?page=1>; rel="next"']]),
                new ApiResponse(200, [], ['Link' => ['<https://example.test/?page=3>; rel="next"']]),
            ] as $response
        ) {
            try {
                Page::fromResponse($response, 1, []);
                self::fail('Expected invalid page data.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            }
        }

        try {
            Page::fromResponse(new ApiResponse(200, [], ['X-WP-TotalPages' => ['1']]), 2, []);
            self::fail('Expected a page range error.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
        }

        try {
            Page::fromResponse(new ApiResponse(200, [], [
                'Link' => ['<https://example.test/?page=2>; rel="prev"'],
            ]), 2, []);
            self::fail('Expected a previous link error.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
        }

        try {
            Page::fromResponse(new ApiResponse(200, [], [
                'Link' => ['<https://example.test/?page=2>; rel="prev"'],
            ]), 4, []);
            self::fail('Expected a skipped previous page error.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
        }
    }

    public function testMalformedLinksAreRejected(): void
    {
        foreach (
            [
                '<https://example.test/wp-json/wp/v2/posts>; rel="next"',
                '<https://example.test/?page[]=2>; rel="next"',
                '<https://example.test/?page=0>; rel="next"',
                '<https://example.test/?page=999999999999999999999>; rel="next"',
            ] as $link
        ) {
            try {
                Page::fromResponse(new ApiResponse(200, [], ['Link' => [$link]]), 1, []);
                self::fail('Expected invalid Link pagination.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            }
        }
    }
}
