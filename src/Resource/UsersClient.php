<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\UserRecord;
use JOOservices\WordPressSdk\Dto\UserDeletion;
use JOOservices\WordPressSdk\Dto\UserWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed WordPress users collection, item and current-user routes. */
final readonly class UsersClient
{
    private const ROUTE = 'wp/v2/users';

    public function __construct(private SiteClient $site)
    {
    }

    public function create(#[\SensitiveParameter] UserWrite $write): UserRecord
    {
        $body = $write->toBody();
        foreach (['username', 'email', 'password'] as $required) {
            if (! is_string($body[$required] ?? null) || $body[$required] === '') {
                throw new WordPressSdkException(
                    'A required user creation field is missing.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
        }
        return self::record(ApiResponse::fromHttpResult($this->site->request('POST', self::ROUTE, body: $body)));
    }

    public function update(int $id, #[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('POST', self::item($id), $write);
    }

    public function replace(int $id, #[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('PUT', self::item($id), $write);
    }

    public function patch(int $id, #[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('PATCH', self::item($id), $write);
    }

    public function updateMe(#[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('POST', self::ROUTE . '/me', $write);
    }

    public function replaceMe(#[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('PUT', self::ROUTE . '/me', $write);
    }

    public function patchMe(#[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return $this->write('PATCH', self::ROUTE . '/me', $write);
    }

    public function delete(int $id, int $reassign): UserDeletion
    {
        return $this->deleteRoute(self::item($id), $reassign);
    }

    public function deleteMe(int $reassign): UserDeletion
    {
        return $this->deleteRoute(self::ROUTE . '/me', $reassign);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<UserRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read(self::ROUTE, self::withId($filters));
        $raw = array_key_exists('offset', $filters)
            ? Page::fromOffsetResponse($response, $filters)
            : Page::fromResponse($response, $number, $filters);
        return self::typedPage($raw, $filters);
    }

    /** @param array<string, mixed> $filters
     *  @return Page<UserRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        return self::typedPage($this->site->paginate(self::ROUTE, self::withId($filters))->page($number), $filters);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): UserRecord
    {
        return self::record($this->site->read(self::item($id), self::readQuery($context, $fields)));
    }

    /** @param string|list<string>|null $fields */
    public function me(string $context = 'view', string | array | null $fields = null): UserRecord
    {
        return self::record($this->site->read(self::ROUTE . '/me', self::readQuery($context, $fields)));
    }

    private function write(string $method, string $route, #[\SensitiveParameter] UserWrite $write): UserRecord
    {
        return self::record(ApiResponse::fromHttpResult($this->site->request(
            $method,
            $route,
            body: $write->toBody(),
        )));
    }

    private function deleteRoute(string $route, int $reassign): UserDeletion
    {
        if ($reassign < 1) {
            throw new WordPressSdkException(
                'Reassignment user ID must be positive.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $response = ApiResponse::fromHttpResult($this->site->request('DELETE', $route, [
            'force' => true,
            'reassign' => $reassign,
        ]));
        if (! is_array($response->data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid user deletion.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return UserDeletion::fromWordPress($response->data);
    }

    /** @param string|list<string>|null $fields
     *  @return array<string, mixed>
     */
    private static function readQuery(string $context, string | array | null $fields): array
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return self::withId($query);
    }

    private static function item(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('User ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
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
     *  @return Page<UserRecord>
     */
    private static function typedPage(Page $raw, array $filters): Page
    {
        return new Page(
            array_map(static fn(array $item): UserRecord => UserRecord::fromWordPress($item), $raw->items),
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $filters,
        );
    }

    private static function record(ApiResponse $response): UserRecord
    {
        if (! is_array($response->data) || ($response->data !== [] && array_is_list($response->data))) {
            throw new WordPressSdkException(
                'WordPress returned invalid user data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return UserRecord::fromWordPress($response->data);
    }
}
