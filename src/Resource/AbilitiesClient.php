<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\AbilityCategoryRecord;
use JOOservices\WordPressSdk\Dto\AbilityInput;
use JOOservices\WordPressSdk\Dto\AbilityRecord;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Discover and execute WordPress REST-exposed Abilities through the current identity. */
final readonly class AbilitiesClient
{
    private const BASE = 'wp-abilities/v1';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return Page<AbilityRecord>
     */
    public function list(int $page = 1, array $filters = []): Page
    {
        return $this->collection(self::BASE . '/abilities', $page, $filters, AbilityRecord::fromWordPress(...));
    }

    /** @param array<string, mixed> $query */
    public function get(string $name, array $query = []): AbilityRecord
    {
        $data = $this->site->read(self::BASE . '/abilities/' . self::name($name), $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $record = AbilityRecord::fromWordPress($data);
        if ($record->name !== $name) {
            throw self::invalid();
        }
        return $record;
    }

    /** @param array<string, mixed> $filters
     *  @return Page<AbilityCategoryRecord>
     */
    public function categories(int $page = 1, array $filters = []): Page
    {
        return $this->collection(
            self::BASE . '/categories',
            $page,
            $filters,
            AbilityCategoryRecord::fromWordPress(...),
        );
    }

    /** @param array<string, mixed> $query */
    public function getCategory(string $slug, array $query = []): AbilityCategoryRecord
    {
        $data = $this->site->read(self::BASE . '/categories/' . self::slug($slug), $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $record = AbilityCategoryRecord::fromWordPress($data);
        if ($record->slug !== $slug) {
            throw self::invalid();
        }
        return $record;
    }

    /** Choose the method required by the ability's current WordPress annotations. */
    public function run(string $name, ?AbilityInput $input = null): ApiResponse
    {
        $annotations = $this->get($name)->meta['annotations'] ?? [];
        if (! is_array($annotations)) {
            throw self::invalid();
        }
        $method = ($annotations['readonly'] ?? null) === true
            ? 'GET'
            : (
                ($annotations['destructive'] ?? null) === true && ($annotations['idempotent'] ?? null) === true
                    ? 'DELETE' : 'POST'
            );

        return $this->runWithMethod($name, $method, $input);
    }

    /** Explicit method for callers that need to test or enforce a particular REST contract. */
    public function runWithMethod(string $name, string $method, ?AbilityInput $input = null): ApiResponse
    {
        $route = self::BASE . '/abilities/' . self::name($name) . '/run';
        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new WordPressSdkException('Invalid Ability method.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $params = $input === null ? [] : ['input' => $input->value];
        $response = in_array($method, ['GET', 'DELETE'], true)
            ? $this->site->request($method, $route, $params)
            : $this->site->request($method, $route, [], $params);

        return ApiResponse::fromHttpResult($response);
    }

    /** @template T
     *  @param array<string, mixed> $filters
     *  @param callable(array<array-key, mixed>): T $map
     *  @return Page<T>
     */
    private function collection(string $route, int $number, array $filters, callable $map): Page
    {
        if ($number < 1 || array_key_exists('page', $filters)) {
            throw new WordPressSdkException(
                'Invalid Ability page arguments.',
                sdkCode: 'wordpresssdk.pagination.invalid',
            );
        }
        $page = Page::fromResponse(
            $this->site->read($route, [...$filters, 'page' => $number]),
            $number,
            $filters,
        );
        $items = [];
        foreach ($page->items as $item) {
            $items[] = $map($item);
        }
        return new Page(
            $items,
            $page->number,
            $page->total,
            $page->totalPages,
            $page->nextPage,
            $page->previousPage,
            $page->filters,
        );
    }

    private static function name(string $name): string
    {
        if (preg_match('~^[A-Za-z0-9/-]+$~D', $name) !== 1) {
            throw new WordPressSdkException('Invalid Ability name.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $name;
    }

    private static function slug(string $slug): string
    {
        if (preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid Ability category slug.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $slug;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress Ability response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
