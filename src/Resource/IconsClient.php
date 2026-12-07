<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\IconRecord;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read icon library entries from the version-specific stock REST routes. */
final readonly class IconsClient
{
    private const BASE = 'wp/v2/icons';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<IconRecord>
     */
    public function list(int $page = 1, array $filters = []): Page
    {
        if ($page < 1 || array_key_exists('page', $filters)) {
            throw new WordPressSdkException('Invalid icon page.', sdkCode: 'wordpresssdk.pagination.invalid');
        }
        if (isset($filters['collection'])) {
            if (! is_string($filters['collection'])) {
                throw new WordPressSdkException(
                    'Invalid icon collection filter.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            IconCollectionsClient::checkSlug($filters['collection']);
            if (! in_array('GET', $this->site->discovery()->options('wp/v2/icon-collections')->methods, true)) {
                throw new WordPressSdkException(
                    'Icon collection filtering is unavailable on this WordPress version.',
                    sdkCode: 'wordpresssdk.route.unavailable',
                );
            }
        }
        return $this->page(self::BASE, $page, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<IconRecord>
     */
    public function inCollection(string $slug, int $page = 1, array $filters = []): Page
    {
        IconCollectionsClient::checkSlug($slug);
        if ($page < 1 || array_key_exists('page', $filters) || array_key_exists('collection', $filters)) {
            throw new WordPressSdkException(
                'Invalid icon collection filters.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $this->page(self::BASE . '/' . $slug, $page, $filters);
    }

    /** @param array<string, mixed> $query */
    public function get(string $name, array $query = []): IconRecord
    {
        $parts = explode('/', $name);
        if (count($parts) !== 2) {
            throw new WordPressSdkException('Invalid icon name.', sdkCode: 'wordpresssdk.request.invalid');
        }
        IconCollectionsClient::checkSlug($parts[0]);
        IconCollectionsClient::checkSlug($parts[1]);
        $data = $this->site->read(self::BASE . '/' . $name, $query)->data;
        if (! is_array($data) || array_is_list($data)) {
            throw self::invalid();
        }
        $record = IconRecord::fromWordPress($data);
        if ($record->name !== $name) {
            throw self::invalid();
        }
        return $record;
    }

    /** @param array<string, mixed> $filters
     *  @return Page<IconRecord>
     */
    private function page(string $route, int $number, array $filters): Page
    {
        $raw = Page::fromResponse($this->site->read($route, [...$filters, 'page' => $number]), $number, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = IconRecord::fromWordPress($item);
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

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid icon response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
