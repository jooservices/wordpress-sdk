<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\SearchResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read-only client for the stock WordPress search route. */
final readonly class SearchClient
{
    private const ROUTE = 'wp/v2/search';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<SearchResult>
     */
    public function list(array $filters = []): Page
    {
        $number = $filters['page'] ?? 1;
        if (is_string($number) && preg_match('/^[0-9]+$/D', $number) === 1) {
            $number = (int) $number;
        }
        if (! is_int($number) || $number < 1) {
            throw new WordPressSdkException(
                'Page number must be positive.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }

        $query = self::withId($filters);
        $raw = Page::fromResponse($this->site->read(self::ROUTE, $query), $number, $filters);
        return self::typedPage($raw, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<SearchResult>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        $raw = $this->site->paginate(self::ROUTE, self::withId($filters))->page($number);
        return self::typedPage($raw, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    private static function withId(array $filters): array
    {
        $fields = $filters['_fields'] ?? null;
        if (is_string($fields) && $fields !== '' && ! in_array('id', array_map('trim', explode(',', $fields)), true)) {
            $filters['_fields'] = $fields . ',id';
        } elseif (is_array($fields) && $fields !== [] && ! in_array('id', $fields, true)) {
            $fields[] = 'id';
            $filters['_fields'] = $fields;
        }
        return $filters;
    }

    /** @param Page<array<array-key, mixed>> $raw
     *  @param array<string, mixed> $filters
     *  @return Page<SearchResult>
     */
    private static function typedPage(Page $raw, array $filters): Page
    {
        return new Page(
            array_map(static fn(array $item): SearchResult => SearchResult::fromWordPress($item), $raw->items),
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $filters,
        );
    }
}
