<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\FontCollectionRecord;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read Font Library collections registered on a WordPress site. */
final readonly class FontCollectionsClient
{
    private const BASE = 'wp/v2/font-collections';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<FontCollectionRecord>
     */
    public function list(int $page = 1, array $filters = []): Page
    {
        if ($page < 1 || array_key_exists('page', $filters)) {
            throw new WordPressSdkException(
                'Invalid font collection page.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }
        $response = $this->site->read(self::BASE, [...$filters, 'page' => $page]);
        $raw = Page::fromResponse($response, $page, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = FontCollectionRecord::fromWordPress($item);
        }
        return new Page(
            $items,
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $raw->filters,
        );
    }

    /** @param array<string, mixed> $query */
    public function get(string $slug, array $query = []): FontCollectionRecord
    {
        if (preg_match('/^[a-z0-9_-]+$/D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid font collection slug.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $data = $this->site->read(self::BASE . '/' . $slug, $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $record = FontCollectionRecord::fromWordPress($data);
        if ($record->slug !== $slug) {
            throw self::invalid();
        }
        return $record;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress font collection response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
