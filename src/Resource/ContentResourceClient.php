<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ContentDeletion;
use JOOservices\WordPressSdk\Dto\ContentRecord;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Shared REST workflow for built-in and discovered content resources. */
abstract readonly class ContentResourceClient
{
    protected function __construct(
        private SiteClient $site,
        private string $route,
        private string $type,
    ) {
    }

    public function revisions(int $parent): RevisionsClient
    {
        return new RevisionsClient($this->site, $this->route, $parent);
    }

    public function autosaves(int $parent): AutosavesClient
    {
        return new AutosavesClient($this->site, $this->route, $parent);
    }

    public function create(ContentWrite $write): ContentRecord
    {
        $result = $this->site->request('POST', $this->route, body: $write->toBody());

        return $this->record(ApiResponse::fromHttpResult($result));
    }

    /**
     * @param array<string, mixed> $filters
     * @return Page<ContentRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        $raw = $this->site->paginate($this->route, self::withIdentityField($filters))->page($number);
        return $this->typedPage($raw, $filters);
    }

    /**
     * Fetch one collection slice with WordPress's complete query surface, including offset.
     * @param array<string, mixed> $filters
     * @return Page<ContentRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::requestedPageNumber($filters);
        $response = $this->site->read($this->route, self::withIdentityField($filters));
        return $this->typedPage(Page::fromResponse($response, $number, $filters), $filters);
    }

    /**
     * @param Page<array<array-key, mixed>> $raw
     * @param array<string, mixed> $filters
     * @return Page<ContentRecord>
     */
    private function typedPage(Page $raw, array $filters): Page
    {
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = ContentRecord::fromWordPress($item, $this->type);
        }

        return new Page(
            $items,
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $filters,
        );
    }

    /** @param array<string, mixed> $filters */
    private static function requestedPageNumber(array $filters): int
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
    private static function withIdentityField(array $filters): array
    {
        $fields = $filters['_fields'] ?? null;
        if (is_string($fields) && $fields !== '') {
            $names = array_map('trim', explode(',', $fields));
            if (! in_array('id', $names, true)) {
                $filters['_fields'] = $fields . ',id';
            }
        } elseif (is_array($fields) && $fields !== []) {
            if (! in_array('id', $fields, true)) {
                $fields[] = 'id';
                $filters['_fields'] = $fields;
            }
        }

        return $filters;
    }

    /** @param list<string>|string|null $fields */
    public function get(
        int $id,
        string $context = 'view',
        ?string $password = null,
        ?int $excerptLength = null,
        array | string | null $fields = null,
    ): ContentRecord {
        $query = ['context' => $context];
        if ($password !== null) {
            $query['password'] = $password;
        }
        if ($excerptLength !== null) {
            $query['excerpt_length'] = $excerptLength;
        }
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }

        return $this->record($this->site->read($this->itemRoute($id), self::withIdentityField($query)));
    }

    public function update(int $id, ContentWrite $write): ContentRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(int $id, ContentWrite $write): ContentRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(int $id, ContentWrite $write): ContentRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(int $id, bool $force = false): ContentDeletion
    {
        $result = $this->site->request('DELETE', $this->itemRoute($id), $force ? ['force' => true] : []);
        $response = ApiResponse::fromHttpResult($result);
        if (! is_array($response->data)) {
            throw self::invalid();
        }

        return ContentDeletion::fromWordPress($response->data, $this->type);
    }

    private function itemRoute(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Content ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }

        return $this->route . '/' . $id;
    }

    private function write(string $method, int $id, ContentWrite $write): ContentRecord
    {
        $result = $this->site->request($method, $this->itemRoute($id), body: $write->toBody());

        return $this->record(ApiResponse::fromHttpResult($result));
    }

    private function record(ApiResponse $response): ContentRecord
    {
        if (! is_array($response->data)) {
            throw self::invalid();
        }

        return ContentRecord::fromWordPress($response->data, $this->type);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid post or page.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
