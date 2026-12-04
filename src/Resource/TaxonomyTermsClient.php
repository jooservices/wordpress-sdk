<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\TermDeletion;
use JOOservices\WordPressSdk\Dto\TermRecord;
use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed term operations on a validated, discovered taxonomy REST route. */
readonly class TaxonomyTermsClient
{
    public function __construct(
        private SiteClient $site,
        public string $route,
        public string $taxonomy,
        public bool $hierarchical,
    ) {
    }

    public function create(TermWrite $write): TermRecord
    {
        $response = ApiResponse::fromHttpResult($this->site->request('POST', $this->route, body: $this->body($write)));
        return $this->record($response);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<TermRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read($this->route, self::withId($filters));
        $raw = array_key_exists('offset', $filters)
            ? Page::fromOffsetResponse($response, $filters)
            : Page::fromResponse($response, $number, $filters);
        return $this->typedPage($raw, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<TermRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        return $this->typedPage($this->site->paginate($this->route, self::withId($filters))->page($number), $filters);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): TermRecord
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return $this->record($this->site->read($this->item($id), self::withId($query)));
    }

    public function update(int $id, TermWrite $write): TermRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(int $id, TermWrite $write): TermRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(int $id, TermWrite $write): TermRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(int $id): TermDeletion
    {
        $response = ApiResponse::fromHttpResult($this->site->request('DELETE', $this->item($id), ['force' => true]));
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        $deletion = TermDeletion::fromWordPress($response->data);
        $this->checkTaxonomy($deletion->record);
        return $deletion;
    }

    private function write(string $method, int $id, TermWrite $write): TermRecord
    {
        $body = $this->body($write);
        if (array_key_exists('id', $body) && $body['id'] !== $id) {
            throw new WordPressSdkException(
                'Term body ID conflicts with route ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $this->record(ApiResponse::fromHttpResult($this->site->request($method, $this->item($id), body: $body)));
    }

    private function item(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Term ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $this->route . '/' . $id;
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
     *  @return Page<TermRecord>
     */
    private function typedPage(Page $raw, array $filters): Page
    {
        return new Page(
            array_map(fn(array $item): TermRecord => $this->recordData($item), $raw->items),
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $filters,
        );
    }

    private function record(ApiResponse $response): TermRecord
    {
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return $this->recordData($response->data);
    }

    /** @param array<array-key, mixed> $data */
    private function recordData(array $data): TermRecord
    {
        $record = TermRecord::fromWordPress($data);
        $this->checkTaxonomy($record);
        return $record;
    }

    private function checkTaxonomy(TermRecord $record): void
    {
        if ($record->taxonomy !== null && $record->taxonomy !== $this->taxonomy) {
            throw self::invalid();
        }
    }

    /** @return array<string, mixed> */
    private function body(TermWrite $write): array
    {
        $body = $write->toBody();
        if (! $this->hierarchical && array_key_exists('parent', $body)) {
            throw new WordPressSdkException(
                'This taxonomy does not support parent terms.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $body;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid term data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
