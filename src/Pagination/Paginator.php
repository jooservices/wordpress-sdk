<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Pagination;

use Generator;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class Paginator
{
    /** @param array<string, scalar|null> $filters */
    public function __construct(
        private RequestExecutor $executor,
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

        $response = $this->executor->request('GET', $this->route, [...$this->filters, 'page' => $number]);

        return Page::fromResponse($response, $number, $this->filters);
    }

    /** @return Generator<int, Page<array<array-key, mixed>>> */
    public function pages(): Generator
    {
        $number = 1;
        while ($number !== null) {
            $page = $this->page($number);
            yield $page;
            $number = $page->nextPage;
        }
    }
}
