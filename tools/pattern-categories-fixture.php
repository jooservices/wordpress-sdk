<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Exercise the stock pattern-category taxonomy through the installed SDK. */
function verifyPatternCategories(SiteClient $admin, SiteClient $subscriber, string $siteUrl, string $password): void
{
    $base = $siteUrl . '/wp-json/wp/v2/wp_pattern_category';
    $raw = static function (string $method, string $path = '') use ($base, $password): array {
        $handle = curl_init($base . $path);
        requireConsumer($handle !== false, 'independent pattern-category HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent pattern-category HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };
    foreach ([
        ['', ['GET', 'POST'], ['name', 'slug', 'description', 'id', 'taxonomy']],
        ['/1', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], ['name', 'slug', 'description', 'id', 'taxonomy']],
    ] as [$path, $methods, $properties]) {
        [$status, $options] = $raw('OPTIONS', $path);
        requireConsumer($status === 200 && is_array($options), 'pattern-category OPTIONS failed');
        $advertised = $options['methods'] ?? [];
        sort($advertised);
        sort($methods);
        requireConsumer($advertised === $methods, 'pattern-category methods drifted');
        $schema = array_keys($options['schema']['properties'] ?? []);
        foreach ($properties as $property) {
            requireConsumer(in_array($property, $schema, true), 'pattern-category schema drifted: ' . $property);
        }
        $write = false;
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            if (in_array('POST', $endpoint['methods'] ?? [], true)) {
                requireConsumer(isset($endpoint['args']['name']), 'pattern-category write arguments drifted');
                $write = true;
            }
        }
        requireConsumer($write, 'pattern-category write endpoint missing');
    }

    $categories = $admin->taxonomy('wp_pattern_category');
    requireConsumer($categories->route === 'wp/v2/wp_pattern_category' && ! $categories->hierarchical, 'pattern-category discovery drifted');
    $slug = 'joowp-pattern-' . bin2hex(random_bytes(4));
    $created = null;
    try {
        $created = $categories->create(new TermWrite(name: 'Pattern tiếng Việt', slug: $slug, description: 'Initial <strong>format</strong>'));
        requireConsumer($created->id > 0 && $created->taxonomy === 'wp_pattern_category', 'pattern-category create failed');
        [$status, $saved] = $raw('GET', '/' . $created->id . '?context=edit');
        requireConsumer($status === 200 && ($saved['slug'] ?? null) === $slug, 'pattern-category create readback failed');
        requireConsumer($categories->get($created->id, 'edit')->name === $saved['name'], 'pattern-category get drifted');
        requireConsumer($categories->get($created->id, 'edit', 'name')->id === $created->id, 'pattern-category sparse get lost ID');
        $page = $categories->list(['include' => [$created->id], 'per_page' => 1]);
        [$status, $rawPage] = $raw('GET', '?include%5B0%5D=' . $created->id . '&per_page=1');
        requireConsumer($status === 200 && count($page->items) === count($rawPage), 'pattern-category list count drifted');
        requireConsumer($page->items[0]->id === $rawPage[0]['id'], 'pattern-category list drifted');
        requireConsumer($categories->page(['include' => [$created->id], 'per_page' => 1], 1)->items[0]->id === $created->id, 'pattern-category page failed');

        foreach (['update', 'replace', 'patch'] as $method) {
            $description = 'JOOWP-185 ' . $method . ' <em>format</em>';
            $record = $categories->{$method}($created->id, new TermWrite(description: $description));
            [$status, $readback] = $raw('GET', '/' . $created->id . '?context=edit');
            requireConsumer($status === 200 && $record->description === $description, 'pattern-category ' . $method . ' failed');
            requireConsumer(($readback['description'] ?? null) === $description, 'pattern-category ' . $method . ' readback failed');
        }

        try {
            $subscriber->taxonomy('wp_pattern_category')->create(new TermWrite(name: 'Forbidden'));
            throw new RuntimeException('consumer: subscriber created pattern category');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'pattern-category permission category mismatch');
        }
        try {
            $categories->get(999999999);
            throw new RuntimeException('consumer: missing pattern category succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'pattern-category missing category mismatch');
        }
        requireConsumer($categories->delete($created->id)->record->id === $created->id, 'pattern-category delete failed');
        [$status, $missing] = $raw('GET', '/' . $created->id);
        requireConsumer($status === 404 && is_array($missing), 'pattern-category still readable after deletion');
        $created = null;
    } finally {
        if ($created !== null) {
            $categories->delete($created->id);
        }
    }
}
