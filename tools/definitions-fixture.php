<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\PostTypeDefinition;
use JOOservices\WordPressSdk\Dto\StatusDefinition;
use JOOservices\WordPressSdk\Dto\TaxonomyDefinition;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** A separate cURL read proves the installed SDK did not merely echo its own DTO. */
function independentDefinitionRead(
    string $siteUrl,
    string $adminPassword,
    string $family,
    ?string $slug = null,
    array $query = [],
    int $expectedStatus = 200,
): array {
    requireConsumer(in_array($family, ['taxonomies', 'types', 'statuses'], true), 'invalid definition family');
    requireConsumer($slug === null || preg_match('/^[a-z0-9_-]+$/D', $slug) === 1, 'invalid definition slug');
    $url = $siteUrl . '/wp-json/wp/v2/' . $family . ($slug === null ? '' : '/' . $slug);
    if ($query !== []) {
        $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($url);
    requireConsumer($handle !== false, 'independent definition HTTP client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === $expectedStatus, 'independent definition HTTP status mismatch');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent definition response malformed');
    return $data;
}

/** Installed Composer consumer flow for the six stock definition GET operations. */
function verifyDefinitionResources(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
): void {
    $cases = [
        ['taxonomies', 'taxonomies', 'sdk_genre', TaxonomyDefinition::class, ['context', 'type'], ['context', 'taxonomy']],
        ['postTypes', 'types', 'sdk_book', PostTypeDefinition::class, ['context'], ['context', 'type']],
        ['statuses', 'statuses', 'publish', StatusDefinition::class, ['context'], ['context', 'status']],
    ];
    foreach ($cases as [$method, $family, $slug, $class, $collectionArgs, $itemArgs]) {
        $client = $admin->{$method}();
        $filters = ['context' => 'edit'];
        if ($family === 'taxonomies') {
            $filters['type'] = 'sdk_book';
        }
        $typed = $client->list($filters);
        $raw = independentDefinitionRead($siteUrl, $adminPassword, $family, query: $filters);
        requireConsumer(isset($typed->items[$slug]) && $typed->items[$slug] instanceof $class, 'typed definition collection missing ' . $slug);
        requireConsumer(($raw[$slug]['slug'] ?? null) === $typed->items[$slug]->slug, 'independent definition collection mismatch ' . $slug);
        $item = $client->get($slug, 'edit');
        $rawItem = independentDefinitionRead($siteUrl, $adminPassword, $family, $slug, ['context' => 'edit']);
        requireConsumer($item instanceof $class && $item->slug === ($rawItem['slug'] ?? null), 'independent definition item mismatch ' . $slug);

        foreach ([[$family, $collectionArgs], [$family . '/' . $slug, $itemArgs]] as [$route, $expectedArgs]) {
            $options = json_decode($admin->request('OPTIONS', 'wp/v2/' . $route)->body, true, 512, JSON_THROW_ON_ERROR);
            requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'definition OPTIONS missing ' . $route);
            $advertised = null;
            foreach ($options['endpoints'] as $endpoint) {
                if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
                    $advertised = array_keys($endpoint['args'] ?? []);
                    break;
                }
            }
            requireConsumer(is_array($advertised), 'definition GET OPTIONS missing ' . $route);
            sort($advertised);
            sort($expectedArgs);
            requireConsumer($advertised === $expectedArgs, 'definition GET arguments drift ' . $route);
        }
    }
    $taxonomy = $admin->taxonomies()->get('sdk_genre', 'edit');
    requireConsumer($taxonomy->hierarchical === true && $taxonomy->restNamespace === 'sdk/v1'
        && $taxonomy->restBase === 'genres' && in_array('sdk_book', $taxonomy->types ?? [], true),
        'custom taxonomy definition lost attributes');
    $type = $admin->postTypes()->get('sdk_book', 'edit');
    requireConsumer($type->restNamespace === 'sdk/v1' && $type->restBase === 'library-items'
        && in_array('sdk_genre', $type->taxonomies ?? [], true), 'custom type definition lost attributes');
    $stock = $admin->taxonomies()->list()->items;
    requireConsumer(isset($stock['category'], $stock['post_tag'], $stock['sdk_genre']), 'stock/custom taxonomies missing');
    requireConsumer(! isset($stock['sdk_hidden']), 'hidden taxonomy leaked into definition collection');
    try {
        $admin->taxonomies()->get('sdk_hidden');
        throw new RuntimeException('consumer: hidden taxonomy was exposed');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden',
            'hidden taxonomy error category: ' . $error->errorCode());
    }
    try {
        $admin->postTypes()->get('sdk_missing');
        throw new RuntimeException('consumer: missing type was exposed');
    } catch (WordPressSdkException $error) {
        requireConsumer(in_array($error->errorCode(), ['wordpresssdk.resource.missing', 'wordpresssdk.route.unavailable'], true),
            'missing type error category');
    }
    try {
        $subscriber->postTypes()->get('sdk_book', 'edit');
        throw new RuntimeException('consumer: subscriber read edit definition');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'definition edit permission category');
    }
}
