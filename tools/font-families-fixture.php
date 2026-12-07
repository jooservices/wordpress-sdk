<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\FontFamilyUpdate;
use JOOservices\WordPressSdk\Dto\FontFamilyWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyFontFamilies(SiteClient $admin, SiteClient $subscriber, SiteClient $anonymous, string $siteUrl, string $password): void
{
    $base = $siteUrl . '/wp-json/wp/v2/font-families';
    $raw = static function (string $method, string $path = '') use ($base, $password): array {
        $handle = curl_init($base . $path);
        requireConsumer($handle !== false, 'independent font-family HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent font-family HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };
    foreach ([
        ['', ['GET', 'POST'], ['font_faces', 'font_family_settings', 'id', 'theme_json_version']],
        ['/1', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], ['font_faces', 'font_family_settings', 'id', 'theme_json_version']],
    ] as [$path, $methods, $properties]) {
        [$status, $options] = $raw('OPTIONS', $path);
        requireConsumer($status === 200 && is_array($options), 'font-family OPTIONS failed');
        $actualMethods = $options['methods'] ?? [];
        sort($actualMethods);
        sort($methods);
        requireConsumer($actualMethods === $methods, 'font-family OPTIONS methods drifted');
        $actualProperties = array_keys($options['schema']['properties'] ?? []);
        sort($actualProperties);
        requireConsumer($actualProperties === $properties, 'font-family OPTIONS schema drifted');
        $endpoints = $options['endpoints'] ?? [];
        requireConsumer(is_array($endpoints), 'font-family OPTIONS endpoints missing');
        $foundWrite = false;
        foreach ($endpoints as $endpoint) {
            if (in_array('POST', $endpoint['methods'] ?? [], true)) {
                $args = $endpoint['args'] ?? [];
                requireConsumer(($args['font_family_settings']['type'] ?? null) === 'string', 'font settings arg drifted');
                $foundWrite = true;
            }
        }
        requireConsumer($foundWrite, 'font-family write endpoint missing');
    }

    $families = $admin->fontFamilies();
    $slug = 'joowp-font-' . bin2hex(random_bytes(4));
    $created = null;
    try {
        $created = $families->create(new FontFamilyWrite([
            'name' => 'JOO Font', 'slug' => $slug, 'fontFamily' => 'system-ui',
        ]));
        requireConsumer($created->id > 0 && ($created->settings['slug'] ?? null) === $slug, 'font family create failed');
        [$status, $rawCreated] = $raw('GET', '/' . $created->id . '?context=edit');
        requireConsumer($status === 200 && $created->data === $rawCreated, 'font-family create/readback changed by SDK');

        $page = $families->list(['include' => [$created->id], 'per_page' => 1, 'context' => 'edit']);
        [$status, $rawList] = $raw('GET', '?include=' . $created->id . '&per_page=1&context=edit');
        requireConsumer($status === 200 && count($page->items) === count($rawList), 'font-family list count drifted');
        requireConsumer($page->items[0]->data === $rawList[0], 'font-family list changed by SDK');
        $projected = $families->get($created->id, 'edit', ['font_family_settings']);
        requireConsumer($projected->id === $created->id && $projected->settings !== null, 'font-family projection lost ID');

        $updated = $families->update($created->id, new FontFamilyUpdate(['name' => 'Font tiếng Việt']));
        requireConsumer(($updated->settings['name'] ?? null) === 'Font tiếng Việt', 'font family update lost Unicode');
        [$status, $rawUpdated] = $raw('GET', '/' . $created->id . '?context=edit');
        requireConsumer($status === 200 && $updated->data === $rawUpdated, 'font-family update/readback changed by SDK');
        requireConsumer(($rawUpdated['font_family_settings']['slug'] ?? null) === $slug, 'font family slug changed');

        foreach ([
            [static fn() => $anonymous->fontFamilies()->list(), 'wordpresssdk.auth.unauthorized'],
            [static fn() => $subscriber->fontFamilies()->get($created->id), 'wordpresssdk.auth.forbidden'],
            [static fn() => $families->get(999999999), 'wordpresssdk.resource.missing'],
        ] as [$action, $code]) {
            try {
                $action();
                throw new RuntimeException('consumer: font-family permission or missing check succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'font-family error category mismatch');
            }
        }

        $deletion = $families->delete($created->id);
        requireConsumer($deletion->deleted && $deletion->record->id === $created->id, 'font-family delete failed');
        [$status, $missing] = $raw('GET', '/' . $created->id);
        requireConsumer($status === 404 && is_array($missing), 'font-family still readable after deletion');
        $created = null;
    } finally {
        if ($created !== null) {
            $families->delete($created->id);
        }
    }
}
