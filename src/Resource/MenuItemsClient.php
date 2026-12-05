<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\MenuItemDeletion;
use JOOservices\WordPressSdk\Dto\MenuItemRecord;
use JOOservices\WordPressSdk\Dto\MenuItemWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed classic-menu item CRUD; autosaves are a separate resource. */
final readonly class MenuItemsClient
{
    private const ROUTE = 'wp/v2/menu-items';

    public function __construct(private SiteClient $site)
    {
    }

    public function create(MenuItemWrite $write): MenuItemRecord
    {
        $response = ApiResponse::fromHttpResult($this->site->request('POST', self::ROUTE, body: $write->toBody()));
        return self::record($response);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MenuItemRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read(self::ROUTE, self::withId($filters));
        $raw = array_key_exists('offset', $filters)
            ? Page::fromOffsetResponse($response, $filters)
            : Page::fromResponse($response, $number, $filters);
        return self::typedPage($raw);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MenuItemRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        $raw = $this->site->paginate(self::ROUTE, self::withId($filters))->page($number);
        return self::typedPage($raw);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): MenuItemRecord
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return self::record($this->site->read(self::itemRoute($id), self::withId($query)));
    }

    public function update(int $id, MenuItemWrite $write): MenuItemRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(int $id, MenuItemWrite $write): MenuItemRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(int $id, MenuItemWrite $write): MenuItemRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(int $id, bool $force = true): MenuItemDeletion
    {
        $response = ApiResponse::fromHttpResult(
            $this->site->request('DELETE', self::itemRoute($id), ['force' => $force]),
        );
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return MenuItemDeletion::fromWordPress($response->data);
    }

    private function write(string $method, int $id, MenuItemWrite $write): MenuItemRecord
    {
        $body = $write->toBody();
        if (array_key_exists('id', $body) && $body['id'] !== $id) {
            throw new WordPressSdkException(
                'Menu item body ID conflicts with route ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return self::record(ApiResponse::fromHttpResult(
            $this->site->request($method, self::itemRoute($id), body: $body),
        ));
    }

    private static function itemRoute(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Menu item ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $id;
    }

    /** @param array<string, mixed> $filters */
    private static function pageNumber(array $filters): int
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
        return $number;
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    private static function withId(array $filters): array
    {
        $fields = $filters['_fields'] ?? null;
        if (is_string($fields) && $fields !== '') {
            if (! in_array('id', array_map('trim', explode(',', $fields)), true)) {
                $filters['_fields'] = $fields . ',id';
            }
        } elseif (is_array($fields) && $fields !== [] && ! in_array('id', $fields, true)) {
            $fields[] = 'id';
            $filters['_fields'] = $fields;
        }
        return $filters;
    }

    /** @param Page<array<array-key, mixed>> $page
     *  @return Page<MenuItemRecord>
     */
    private static function typedPage(Page $page): Page
    {
        return new Page(
            array_map(static fn(array $item): MenuItemRecord => MenuItemRecord::fromWordPress($item), $page->items),
            $page->number,
            $page->total,
            $page->totalPages,
            $page->nextPage,
            $page->previousPage,
            $page->filters,
        );
    }

    private static function record(ApiResponse $response): MenuItemRecord
    {
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return MenuItemRecord::fromWordPress($response->data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid menu item data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
