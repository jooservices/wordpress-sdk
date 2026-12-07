<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\FontFamilyDeletion;
use JOOservices\WordPressSdk\Dto\FontFamilyRecord;
use JOOservices\WordPressSdk\Dto\FontFamilyWrite;
use JOOservices\WordPressSdk\Dto\FontFamilyUpdate;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Stock wp/v2/font-families CRUD. Font faces are a separate child resource. */
final readonly class FontFamiliesClient
{
    private const BASE = 'wp/v2/font-families';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<FontFamilyRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read(self::BASE, self::withId($filters));
        $raw = array_key_exists('offset', $filters)
            ? Page::fromOffsetResponse($response, $filters)
            : Page::fromResponse($response, $number, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = FontFamilyRecord::fromWordPress($item);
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

    /** @param array<string, mixed> $filters
     *  @return Page<FontFamilyRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        return $this->list([...$filters, 'page' => $number]);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): FontFamilyRecord
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return $this->record($this->site->read(self::itemRoute($id), self::withId($query)), $id);
    }

    public function create(FontFamilyWrite $write): FontFamilyRecord
    {
        return $this->record(ApiResponse::fromHttpResult(
            $this->site->request('POST', self::BASE, body: $write->toBody()),
        ));
    }

    public function update(int $id, FontFamilyUpdate $write): FontFamilyRecord
    {
        return $this->record(ApiResponse::fromHttpResult(
            $this->site->request('POST', self::itemRoute($id), body: $write->toBody()),
        ), $id);
    }

    public function delete(int $id, bool $force = true): FontFamilyDeletion
    {
        $response = ApiResponse::fromHttpResult(
            $this->site->request('DELETE', self::itemRoute($id), ['force' => $force]),
        );
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        $result = FontFamilyDeletion::fromWordPress($response->data);
        if ($result->record->id !== $id) {
            throw self::invalid();
        }
        return $result;
    }

    private function record(ApiResponse $response, ?int $id = null): FontFamilyRecord
    {
        if (! is_array($response->data) || array_is_list($response->data)) {
            throw self::invalid();
        }
        $record = FontFamilyRecord::fromWordPress($response->data);
        if ($id !== null && $record->id !== $id) {
            throw self::invalid();
        }
        return $record;
    }

    private static function itemRoute(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException(
                'Font-family ID must be positive.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return self::BASE . '/' . $id;
    }

    /** @param array<string, mixed> $filters */
    private static function pageNumber(array $filters): int
    {
        $number = $filters['page'] ?? 1;
        if (is_string($number) && preg_match('/^[0-9]+$/D', $number) === 1) {
            $number = (int) $number;
        }
        if (! is_int($number) || $number < 1) {
            throw new WordPressSdkException('Invalid font-family page.', sdkCode: 'wordpresssdk.pagination.invalid');
        }
        return $number;
    }

    /** @param array<string, mixed> $query
     *  @return array<string, mixed>
     */
    private static function withId(array $query): array
    {
        $fields = $query['_fields'] ?? null;
        if (is_string($fields) && $fields !== '') {
            if (! in_array('id', array_map('trim', explode(',', $fields)), true)) {
                $query['_fields'] = $fields . ',id';
            }
        } elseif (is_array($fields) && $fields !== [] && ! in_array('id', $fields, true)) {
            $fields[] = 'id';
            $query['_fields'] = $fields;
        }
        return $query;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-family response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
