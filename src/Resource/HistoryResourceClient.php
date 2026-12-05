<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\RevisionRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Shared capability-aware REST flow for revisions and autosaves. */
abstract readonly class HistoryResourceClient
{
    private string $route;

    protected function __construct(
        private SiteClient $site,
        private int $parent,
        string $contentRoute,
        string $segment,
    ) {
        if ($parent < 1) {
            throw new WordPressSdkException('Content ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $this->route = $contentRoute . '/' . $parent . '/' . $segment;
    }

    /**
     * Fetch one collection slice with the WordPress query surface.
     * @param array<string, mixed> $filters
     * @return Page<RevisionRecord>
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
        $response = $this->send('GET', null, $filters);
        $raw = Page::fromResponse($response, $number, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = RevisionRecord::fromWordPress($item, $this->parent);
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

    public function get(int $id, string $context = 'view'): RevisionRecord
    {
        $record = $this->record($this->send('GET', $id, ['context' => $context]));
        if ($record->id !== $id) {
            throw new WordPressSdkException(
                'WordPress returned a different history item.',
                sdkCode: 'wordpresssdk.resource.missing',
            );
        }
        return $record;
    }

    /** @param array<string, mixed> $query
     *  @param array<string, mixed>|null $body
     */
    protected function send(string $method, ?int $id = null, array $query = [], ?array $body = null): ApiResponse
    {
        if ($id !== null && $id < 1) {
            throw new WordPressSdkException('Revision ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $route = $this->route . ($id === null ? '' : '/' . $id);
        $options = $this->site->discovery()->options($route);
        if (! in_array($method, $options->methods, true)) {
            throw new WordPressSdkException(
                'The history REST operation is unavailable.',
                sdkCode: 'wordpresssdk.route.unavailable',
            );
        }

        return ApiResponse::fromHttpResult($this->site->request($method, $route, $query, $body));
    }

    protected function record(ApiResponse $response): RevisionRecord
    {
        if (! is_array($response->data)) {
            throw new WordPressSdkException(
                'WordPress returned an invalid revision or autosave.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return RevisionRecord::fromWordPress($response->data, $this->parent);
    }

    protected function parentId(): int
    {
        return $this->parent;
    }
}
