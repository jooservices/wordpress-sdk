<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentRestIndex(string $siteUrl, string $route): array
{
    $target = $siteUrl . '/wp-json/' . $route;
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent REST index client missing');
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent REST index GET failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data) && ! array_is_list($data), 'independent REST index malformed');
    return $data;
}

function verifyRestIndexes(SiteClient $anonymous, string $siteUrl): void
{
    $discovery = $anonymous->discovery();
    $site = $discovery->siteIndex();
    $rawSite = independentRestIndex($siteUrl, '');
    requireConsumer($site->data === $rawSite, 'site REST index metadata changed by SDK');
    requireConsumer($site->name === ($rawSite['name'] ?? null), 'site index name mismatch');
    requireConsumer($site->url === ($rawSite['url'] ?? null), 'site index URL mismatch');
    requireConsumer($site->home === ($rawSite['home'] ?? null), 'site index home mismatch');
    requireConsumer($site->description === ($rawSite['description'] ?? null), 'site index description mismatch');
    requireConsumer(count($site->routes->routes) === count($rawSite['routes'] ?? []), 'site index route count mismatch');
    foreach ($rawSite['routes'] as $route => $metadata) {
        requireConsumer(
            $site->routes->advertisedMethods($route) === ($metadata['methods'] ?? null),
            'site index route methods mismatch',
        );
    }

    foreach (['oembed/1.0', 'wp-abilities/v1', 'wp-block-editor/v1', 'wp-site-health/v1', 'wp/v2'] as $name) {
        requireConsumer($site->routes->hasNamespace($name), 'stock REST namespace missing from site index');
        $section = $discovery->namespaceIndex($name);
        $rawSection = independentRestIndex($siteUrl, $name);
        requireConsumer($section->namespace === $name, 'namespace identity mismatch');
        requireConsumer($section->data === $rawSection, 'namespace REST metadata changed by SDK');
        requireConsumer(count($section->routes->routes) === count($rawSection['routes'] ?? []), 'namespace route count mismatch');
        foreach ($rawSection['routes'] as $route => $metadata) {
            requireConsumer(
                $section->routes->advertisedMethods($route) === ($metadata['methods'] ?? null),
                'namespace route methods mismatch',
            );
        }
    }
}
