<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\CommentDeletion;
use JOOservices\WordPressSdk\Dto\CommentRecord;
use JOOservices\WordPressSdk\Dto\CommentWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed client for the seven stock WordPress comment REST operations. */
final readonly class CommentsClient
{
    private const ROUTE = 'wp/v2/comments';

    public function __construct(private SiteClient $site)
    {
    }

    public function create(CommentWrite $write): CommentRecord
    {
        return self::record(ApiResponse::fromHttpResult($this->site->request(
            'POST',
            self::ROUTE,
            body: $write->toBody(),
        )));
    }

    /** @param array<string, mixed> $filters
     *  @return Page<CommentRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read(self::ROUTE, self::withId($filters));
        return self::typedPage(Page::fromResponse($response, $number, $filters), $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<CommentRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        $raw = $this->site->paginate(self::ROUTE, self::withId($filters))->page($number);
        return self::typedPage($raw, $filters);
    }

    /** @param string|list<string>|null $fields */
    public function get(
        int $id,
        string $context = 'view',
        ?string $password = null,
        string | array | null $fields = null,
    ): CommentRecord {
        $query = ['context' => $context];
        if ($password !== null) {
            $query['password'] = $password;
        }
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return self::record($this->site->read(self::item($id), self::withId($query)));
    }

    public function update(int $id, CommentWrite $write): CommentRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(int $id, CommentWrite $write): CommentRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(int $id, CommentWrite $write): CommentRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(int $id, bool $force = false, ?string $password = null): CommentDeletion
    {
        $query = $force ? ['force' => true] : [];
        if ($password !== null) {
            $query['password'] = $password;
        }
        $response = ApiResponse::fromHttpResult($this->site->request('DELETE', self::item($id), $query));
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return CommentDeletion::fromWordPress($response->data);
    }

    private function write(string $method, int $id, CommentWrite $write): CommentRecord
    {
        $body = $write->toBody();
        if (array_key_exists('id', $body) && $body['id'] !== $id) {
            throw new WordPressSdkException(
                'Comment body ID conflicts with route ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return self::record(ApiResponse::fromHttpResult($this->site->request(
            $method,
            self::item($id),
            body: $body,
        )));
    }

    private static function item(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Comment ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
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
     *  @return Page<CommentRecord>
     */
    private static function typedPage(Page $raw, array $filters): Page
    {
        $items = array_map(static fn(array $item): CommentRecord => CommentRecord::fromWordPress($item), $raw->items);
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

    private static function record(ApiResponse $response): CommentRecord
    {
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return CommentRecord::fromWordPress($response->data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid comment data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
