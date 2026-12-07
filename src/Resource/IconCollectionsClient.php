<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\IconCollectionRecord;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** WordPress 7.1 icon collection reads. */
final readonly class IconCollectionsClient
{
    private const BASE = 'wp/v2/icon-collections';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<IconCollectionRecord>
     */
    public function list(int $page = 1, array $filters = []): Page
    {
        if ($page < 1 || array_key_exists('page', $filters)) {
            throw new WordPressSdkException(
                'Invalid icon collection page.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }
        $response = $this->site->read(self::BASE, [...$filters, 'page' => $page]);
        $raw = Page::fromResponse($response, $page, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = IconCollectionRecord::fromWordPress($item);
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
    public function get(string $slug, array $query = []): IconCollectionRecord
    {
        self::checkSlug($slug);
        $data = $this->site->read(self::BASE . '/' . $slug, $query)->data;
        if (! is_array($data) || array_is_list($data)) {
            throw self::invalid();
        }
        $record = IconCollectionRecord::fromWordPress($data);
        if ($record->slug !== $slug) {
            throw self::invalid();
        }
        return $record;
    }

    public static function checkSlug(string $slug): void
    {
        if (preg_match('/^[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?$/D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid icon collection slug.', sdkCode: 'wordpresssdk.request.invalid');
        }
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid icon collection response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
