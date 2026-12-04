<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\MediaDeletion;
use JOOservices\WordPressSdk\Dto\MediaRecord;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed client for the WordPress attachment and image-action routes. */
final readonly class MediaClient
{
    private const ROUTE = 'wp/v2/media';

    public function __construct(private SiteClient $site)
    {
    }

    public function uploads(): MediaUploadsClient
    {
        return new MediaUploadsClient($this->site);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MediaRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        $raw = $this->site->paginate(self::ROUTE, self::withId($filters))->page($number);
        return self::typedPage($raw, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<MediaRecord>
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
        $response = $this->site->read(self::ROUTE, self::withId($filters));
        return self::typedPage(Page::fromResponse($response, $number, $filters), $filters);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): MediaRecord
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return self::record($this->site->read(self::item($id), self::withId($query)));
    }

    public function update(int $id, MediaWrite $write): MediaRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(int $id, MediaWrite $write): MediaRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(int $id, MediaWrite $write): MediaRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(int $id, bool $force = true): MediaDeletion
    {
        $result = $this->site->request('DELETE', self::item($id), $force ? ['force' => true] : []);
        $response = ApiResponse::fromHttpResult($result);
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return MediaDeletion::fromWordPress($response->data);
    }

    /** @param array<string, mixed> $edits */
    public function edit(int $id, array $edits): MediaRecord
    {
        self::validateBodyId($id, $edits);
        $result = $this->site->request('POST', self::item($id) . '/edit', body: $edits);
        return self::record(ApiResponse::fromHttpResult($result));
    }

    public function postProcess(int $id): MediaRecord
    {
        return self::record(ApiResponse::fromHttpResult($this->site->request(
            'POST',
            self::item($id) . '/post-process',
            body: ['action' => 'create-image-subsizes'],
        )));
    }

    private function write(string $method, int $id, MediaWrite $write): MediaRecord
    {
        $body = $write->toBody();
        self::validateBodyId($id, $body);
        $result = $this->site->request($method, self::item($id), body: $body);
        return self::record(ApiResponse::fromHttpResult($result));
    }

    /** @param array<string, mixed> $body */
    private static function validateBodyId(int $id, array $body): void
    {
        if (array_key_exists('id', $body) && $body['id'] !== $id) {
            throw new WordPressSdkException(
                'Media body ID conflicts with the route ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }

    private static function item(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Media ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $id;
    }

    /** @param Page<array<array-key, mixed>> $raw
     *  @param array<string, mixed> $filters
     *  @return Page<MediaRecord>
     */
    private static function typedPage(Page $raw, array $filters): Page
    {
        $items = array_map(static fn(array $item): MediaRecord => MediaRecord::fromWordPress($item), $raw->items);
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

    private static function record(ApiResponse $response): MediaRecord
    {
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return MediaRecord::fromWordPress($response->data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid media data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
