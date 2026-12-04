<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Discovery\SiteDiscovery;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Dto\RevisionRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;

/** Shared capability-aware REST flow for revisions and autosaves. */
abstract readonly class HistoryResourceClient
{
    private SiteDiscovery $discovery;
    private string $route;

    protected function __construct(
        private RequestExecutor $executor,
        private int $parent,
        string $contentRoute,
        string $segment,
    ) {
        if ($parent < 1) {
            throw new WordPressSdkException('Content ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $this->route = $contentRoute . '/' . $parent . '/' . $segment;
        $this->discovery = new SiteDiscovery($executor);
    }

    /**
     * Fetch one collection slice with the WordPress query surface.
     * @param array<string, mixed> $filters
     * @return Page<RevisionRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = $filters['page'] ?? 1;
        if (is_string($number) && ctype_digit($number)) {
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
        return $this->record($this->send('GET', $id, ['context' => $context]));
    }

    /** @param array<string, mixed> $query
     *  @param array<array-key, mixed>|null $body
     */
    protected function send(string $method, ?int $id = null, array $query = [], ?array $body = null): RestResponse
    {
        if ($id !== null && $id < 1) {
            throw new WordPressSdkException('Revision ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $route = $this->route . ($id === null ? '' : '/' . $id);
        $capability = $this->discovery->inspect($route);
        $capability->requireRegistered($method);

        return $this->executor->request($method, $route, $query, $body);
    }

    protected function record(RestResponse $response): RevisionRecord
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
