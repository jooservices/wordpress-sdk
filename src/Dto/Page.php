<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Pagination\PaginationLinks;

/** @template T */
final class Page extends Dto
{
    /**
     * @param list<T> $items
     * @param array<string, mixed> $filters
     */
    public function __construct(
        public readonly array $items,
        public readonly int $number,
        public readonly ?int $total,
        public readonly ?int $totalPages,
        public readonly ?int $nextPage,
        public readonly ?int $previousPage,
        public readonly array $filters,
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return self<array<array-key, mixed>>
     */
    public static function fromResponse(ApiResponse $response, int $number, array $filters): self
    {
        $items = self::checkedItems($response);
        [$total, $totalPages] = self::checkedTotals($response, $number, $items);
        [$next, $previous] = self::checkedLinks($response, $number, $totalPages);

        return new self($items, $number, $total, $totalPages, $next, $previous, $filters);
    }

    /** Offset windows do not have page-number navigation, even when WordPress emits Link headers.
     *  @param array<string, mixed> $filters
     *  @return self<array<array-key, mixed>>
     */
    public static function fromOffsetResponse(ApiResponse $response, array $filters): self
    {
        $items = self::checkedItems($response);
        [$total, $totalPages] = self::checkedTotals($response, 1, $items);
        return new self($items, 1, $total, $totalPages, null, null, $filters);
    }

    /** @return list<array<array-key, mixed>> */
    private static function checkedItems(ApiResponse $response): array
    {
        $items = $response->data;
        if (! is_array($items) || ! array_is_list($items)) {
            throw self::invalid('collection');
        }
        foreach ($items as $item) {
            if (! is_array($item)) {
                throw self::invalid('collection item');
            }
        }

        return $items;
    }

    /**
     * @param list<array<array-key, mixed>> $items
     * @return array{?int, ?int}
     */
    private static function checkedTotals(ApiResponse $response, int $number, array $items): array
    {
        $total = $response->total();
        $totalPages = $response->totalPages();
        if (
            ($response->header('X-WP-Total') !== null && $total === null)
            || ($response->header('X-WP-TotalPages') !== null && $totalPages === null)
        ) {
            throw self::invalid('pagination headers');
        }
        if ($totalPages !== null && ($number > max(1, $totalPages) || ($totalPages === 0 && $items !== []))) {
            throw self::invalid('page range');
        }

        return [$total, $totalPages];
    }

    /** @return array{?int, ?int} */
    private static function checkedLinks(ApiResponse $response, int $number, ?int $totalPages): array
    {
        $next = PaginationLinks::page($response, 'next');
        $previous = PaginationLinks::page($response, 'prev');
        $nextFromTotal = $totalPages !== null && $number < $totalPages ? $number + 1 : null;
        self::assertLinkDirection($next, $previous, $nextFromTotal, $number, $totalPages);

        return [
            $next ?? $nextFromTotal,
            $previous ?? ($number > 1 ? $number - 1 : null),
        ];
    }

    private static function assertLinkDirection(
        ?int $next,
        ?int $previous,
        ?int $nextFromTotal,
        int $number,
        ?int $totalPages,
    ): void {
        if (
            ($totalPages !== null && $next !== null && $next !== $nextFromTotal)
            || ($next !== null && $next !== $number + 1)
        ) {
            throw self::invalid('next link');
        }
        if ($previous !== null && $previous !== $number - 1) {
            throw self::invalid('previous link');
        }
    }

    private static function invalid(string $part): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid ' . $part . '.',
            sdkCode: 'wordpresssdk.pagination.invalid',
        );
    }
}
