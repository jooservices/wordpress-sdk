<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Pagination;

use Generator;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\SiteClient;

final readonly class Paginator
{
    /** @param array<string, mixed> $filters */
    public function __construct(
        private SiteClient $site,
        private string $route,
        private array $filters = [],
    ) {
        if (array_key_exists('page', $filters) || array_key_exists('offset', $filters)) {
            throw new WordPressSdkException(
                'Page and offset filters cannot be used with Paginator; pass the page number to page().',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }
    }

    /** @return Page<array<array-key, mixed>> */
    public function page(int $number = 1): Page
    {
        if ($number < 1) {
            throw new WordPressSdkException(
                'Page number must be positive.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }

        $response = $this->site->read($this->route, [...$this->filters, 'page' => $number]);

        return Page::fromResponse($response, $number, $this->filters);
    }

    /** @return Generator<int, Page<array<array-key, mixed>>> */
    public function pages(int $maxPages = 1000): Generator
    {
        if ($maxPages < 1) {
            throw new WordPressSdkException(
                'The page limit must be positive.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }

        $number = 1;
        $count = 0;
        while ($number !== null) {
            if ($count >= $maxPages) {
                throw new WordPressSdkException(
                    'Pagination reached the configured page limit.',
                    sdkCode: 'wordpresssdk.pagination.limit',
                );
            }
            $page = $this->page($number);
            yield $page;
            $number = $page->nextPage;
            $count++;
        }
    }
}
