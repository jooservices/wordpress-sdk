<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyFontCollections(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $base = $siteUrl . '/wp-json/wp/v2/font-collections';
    $raw = static function (string $method, string $path = '', array $query = []) use ($base, $adminPassword): array {
        $url = $base . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $handle = curl_init($url);
        requireConsumer($handle !== false, 'independent font collection HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent font collection HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    foreach ([
        ['', ['context', 'page', 'per_page']],
        ['/joowp-system-fonts', ['context']],
    ] as [$path, $expectedArgs]) {
        [$status, $options] = $raw('OPTIONS', $path);
        requireConsumer($status === 200 && is_array($options), 'font collection OPTIONS failed');
        $endpoint = $options['endpoints'][0] ?? null;
        requireConsumer(is_array($endpoint) && ($endpoint['methods'] ?? null) === ['GET'], 'font collection GET missing');
        $args = array_keys($endpoint['args'] ?? []);
        sort($args);
        sort($expectedArgs);
        requireConsumer($args === $expectedArgs, 'font collection OPTIONS arguments drifted');
        $properties = array_keys($options['schema']['properties'] ?? []);
        sort($properties);
        requireConsumer(
            $properties === ['categories', 'description', 'font_families', 'name', 'slug'],
            'font collection schema drifted',
        );
    }

    $client = $admin->fontCollections();
    $first = $client->list(1, ['per_page' => 1]);
    requireConsumer($first->total !== null && $first->total >= 2, 'font collection fixture not registered');
    requireConsumer(count($first->items) === 1 && $first->nextPage === 2, 'font collection pagination failed');
    $all = $client->list(1, ['per_page' => 100]);
    [$status, $rawAll] = $raw('GET', '', ['per_page' => 100, 'page' => 1]);
    requireConsumer($status === 200 && is_array($rawAll), 'independent font collection list failed');
    requireConsumer(count($all->items) === count($rawAll), 'font collection list count changed by SDK');
    $rawFixture = null;
    foreach ($rawAll as $item) {
        if (is_array($item) && ($item['slug'] ?? null) === 'joowp-system-fonts') {
            $rawFixture = $item;
        }
    }
    requireConsumer(is_array($rawFixture), 'independent font collection fixture missing');
    $fixture = $client->get('joowp-system-fonts');
    requireConsumer($fixture->data === $rawFixture, 'font collection detail changed by SDK');
    requireConsumer($fixture->name === 'JOO System Fonts', 'font collection typed name missing');
    requireConsumer($fixture->description === 'Bộ font hệ thống thử nghiệm.', 'font description lost Unicode');
    requireConsumer(count($fixture->fontFamilies ?? []) === 1, 'font family metadata missing');
    requireConsumer(count($fixture->categories ?? []) === 1, 'font category metadata missing');

    foreach ([
        [static fn() => $anonymous->fontCollections()->list(), 'wordpresssdk.auth.unauthorized'],
        [static fn() => $subscriber->fontCollections()->get('joowp-system-fonts'), 'wordpresssdk.auth.forbidden'],
        [static fn() => $client->get('joowp-missing'), 'wordpresssdk.resource.missing'],
    ] as [$action, $code]) {
        try {
            $action();
            throw new RuntimeException('consumer: forbidden or missing font collection succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'font collection error category mismatch');
        }
    }
}
