<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyIcons(SiteClient $admin, SiteClient $subscriber, SiteClient $anonymous, string $siteUrl, string $password): void
{
    $raw = static function (string $method, string $path) use ($siteUrl, $password): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $path);
        requireConsumer($handle !== false, 'independent icon HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent icon HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };
    [$collectionStatus, $collectionOptions] = $raw('OPTIONS', 'icon-collections');
    [$iconsStatus, $options] = $raw('OPTIONS', 'icons');
    $hasCollections = $collectionStatus === 200 && isset($collectionOptions['endpoints']);
    $hasIcons = $iconsStatus === 200 && isset($options['endpoints']);
    if (! $hasIcons) {
        requireConsumer(! $hasCollections, 'older WordPress has unexpected icon collection route');
        try {
            $admin->icons()->list();
            throw new RuntimeException('consumer: absent icon route succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.route.unavailable', 'absent icon route error mismatch');
        }
        return;
    }
    requireConsumer($iconsStatus === 200, 'icon OPTIONS failed');
    requireConsumer(is_array($options), 'icon OPTIONS invalid');
    requireConsumer(($options['endpoints'][0]['methods'] ?? null) === ['GET'], 'icon GET missing');
    $new = $hasCollections;
    $args = array_keys($options['endpoints'][0]['args'] ?? []);
    sort($args);
    $expected = $new ? ['collection', 'context', 'page', 'per_page', 'search'] : ['context', 'page', 'per_page', 'search'];
    requireConsumer($args === $expected, 'icon OPTIONS arguments drifted');
    $properties = array_keys($options['schema']['properties'] ?? []);
    sort($properties);
    requireConsumer($properties === ($new ? ['collection', 'content', 'label', 'name'] : ['content', 'label', 'name']), 'icon schema drifted');

    $all = $admin->icons()->list(1, ['search' => 'arrow-down-left']);
    [$status, $rawAll] = $raw('GET', 'icons?search=arrow-down-left&page=1');
    requireConsumer($status === 200 && is_array($rawAll) && $rawAll !== [], 'stock icon fixture missing');
    requireConsumer(count($all->items) === count($rawAll), 'icon list count changed by SDK');
    requireConsumer($all->items[0]->data === $rawAll[0], 'icon list data changed by SDK');
    $name = $all->items[0]->name;
    requireConsumer(str_contains($name, '/'), 'stock icon name is not namespaced');
    $detail = $admin->icons()->get($name);
    [$status, $rawDetail] = $raw('GET', 'icons/' . $name);
    requireConsumer($status === 200 && $detail->data === $rawDetail, 'icon detail changed by SDK');
    requireConsumer($detail->content !== null && str_contains($detail->content, '<svg'), 'icon SVG lost');

    if ($new) {
        foreach ([
            ['icon-collections', ['context', 'page', 'per_page', 'search'], ['description', 'label', 'slug']],
            ['icon-collections/core', ['context', 'slug'], ['description', 'label', 'slug']],
            ['icons/core', ['collection', 'context', 'page', 'per_page', 'search'], ['collection', 'content', 'label', 'name']],
            ['icons/' . $name, ['context', 'name'], ['collection', 'content', 'label', 'name']],
        ] as [$path, $expectedArgs, $expectedProperties]) {
            [$status, $routeOptions] = $raw('OPTIONS', $path);
            requireConsumer($status === 200 && ($routeOptions['endpoints'][0]['methods'] ?? null) === ['GET'], 'icon route OPTIONS drifted');
            $routeArgs = array_keys($routeOptions['endpoints'][0]['args'] ?? []);
            $routeProperties = array_keys($routeOptions['schema']['properties'] ?? []);
            sort($routeArgs);
            sort($routeProperties);
            requireConsumer($routeArgs === $expectedArgs && $routeProperties === $expectedProperties, 'icon route schema drifted');
        }
        $collections = $admin->iconCollections()->list();
        [$status, $rawCollections] = $raw('GET', 'icon-collections?page=1');
        requireConsumer($status === 200 && count($collections->items) === count($rawCollections), 'icon collections count drifted');
        requireConsumer($collections->items[0]->data === $rawCollections[0], 'icon collection data changed by SDK');
        $collection = $admin->iconCollections()->get('core');
        [$status, $rawCollection] = $raw('GET', 'icon-collections/core');
        requireConsumer($status === 200 && $collection->data === $rawCollection, 'icon collection detail changed by SDK');
        $within = $admin->icons()->inCollection('core', 1, ['search' => 'arrow-down-left']);
        [$status, $rawWithin] = $raw('GET', 'icons/core?search=arrow-down-left&page=1');
        requireConsumer($status === 200 && count($within->items) === count($rawWithin), 'collection icon count drifted');
        requireConsumer($within->items[0]->data === $rawWithin[0], 'collection icon data changed by SDK');
        $filtered = $admin->icons()->list(1, ['collection' => 'core', 'search' => 'arrow-down-left']);
        requireConsumer($filtered->items[0]->name === $name, 'icon collection filter failed');
    } else {
        foreach (['icon-collections', 'icons/core'] as $path) {
            [$status, $routeOptions] = $raw('OPTIONS', $path);
            requireConsumer($status !== 200 || ! isset($routeOptions['endpoints']), 'older WordPress unexpectedly exposes 7.1 icon route');
        }
        try {
            $admin->iconCollections()->list();
            throw new RuntimeException('consumer: absent icon collection route succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.route.unavailable', 'absent icon collection error mismatch');
        }
        try {
            $admin->icons()->list(1, ['collection' => 'core']);
            throw new RuntimeException('consumer: unsupported icon collection filter succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.route.unavailable', 'unsupported icon filter error mismatch');
        }
    }

    foreach ([
        [static fn() => $anonymous->icons()->list(), 'wordpresssdk.auth.unauthorized'],
        [static fn() => $subscriber->icons()->get($name), 'wordpresssdk.auth.forbidden'],
        [static fn() => $admin->icons()->get('core/joowp-missing'), 'wordpresssdk.resource.missing'],
    ] as [$action, $code]) {
        try {
            $action();
            throw new RuntimeException('consumer: icon permission or missing check unexpectedly succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'icon error category mismatch');
        }
    }
}
