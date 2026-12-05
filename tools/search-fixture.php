<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\SearchResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Verify a Composer-installed consumer against a live WordPress search route. */
function verifySearchResources(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
    int $publishedPostId,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/search')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'search OPTIONS missing');
    $advertised = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $advertised = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    $expected = ['context', 'exclude', 'include', 'page', 'per_page', 'search', 'subtype', 'type'];
    sort($expected);
    requireConsumer(is_array($advertised), 'search GET missing from OPTIONS');
    sort($advertised);
    requireConsumer($advertised === $expected, 'search argument inventory drift');

    $filters = [
        'context' => 'view', 'search' => 'JOOWP-16 stock revision',
        'type' => 'post', 'subtype' => ['post'], 'include' => [$publishedPostId],
        'page' => 1, 'per_page' => 1,
    ];
    $page = $admin->search()->list($filters);
    $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'search', query: $filters);
    requireConsumer(count($page->items) === 1 && count($raw) === 1, 'search result missing');
    $hit = $page->items[0];
    requireConsumer($hit instanceof SearchResult && $hit->id === $publishedPostId, 'typed search identity mismatch');
    requireConsumer(($raw[0]['id'] ?? null) === $hit->id && ($raw[0]['title'] ?? null) === $hit->title, 'independent search read mismatch');
    requireConsumer($hit->type === 'post' && $hit->subtype === 'post' && is_string($hit->url), 'search result fields missing');
    requireConsumer($page->number === 1 && $page->total === 1 && $page->totalPages === 1, 'search pagination metadata mismatch');
    requireConsumer($admin->search()->page(['search' => 'JOOWP-16 stock revision', 'per_page' => 1], 1)->items !== [], 'search paginator failed');
    requireConsumer($admin->search()->list(['search' => 'JOOWP-16 stock revision', 'exclude' => [$publishedPostId]])->items === [], 'search exclude failed');
    requireConsumer($subscriber->search()->list($filters)->items[0]->id === $publishedPostId, 'subscriber search failed');
    requireConsumer($anonymous->search()->list($filters)->items[0]->id === $publishedPostId, 'public search failed');
    requireConsumer($admin->search()->list(['search' => 'JOOWP-16 stock revision', '_fields' => 'title'])->items[0]->id === $publishedPostId, 'sparse search lost identity');

    try {
        $admin->search()->list(['type' => 'invalid']);
        throw new RuntimeException('consumer: invalid search type succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'search invalid argument category');
    }
}
