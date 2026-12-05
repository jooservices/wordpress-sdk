<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MenuWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed Composer consumer compares typed menu locations with independent REST. */
function verifyMenuLocationResources(SiteClient $admin, SiteClient $subscriber, string $url, string $password): void
{
    $menus = $admin->menus();
    $locations = $admin->menuLocations();
    $menuId = null;
    $slug = 'joowp_sdk_primary';
    try {
        $menuId = $menus->create(new MenuWrite(
            name: 'JOOWP-165 ' . bin2hex(random_bytes(4)),
            locations: [$slug],
        ))->id;
        $collectionOptions = json_decode($admin->request('OPTIONS', 'wp/v2/menu-locations')->body,
            true, 512, JSON_THROW_ON_ERROR);
        $itemOptions = json_decode($admin->request('OPTIONS', 'wp/v2/menu-locations/' . $slug)->body,
            true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($collectionOptions) && is_array($itemOptions), 'menu location OPTIONS malformed');
        $properties = array_keys($collectionOptions['schema']['properties'] ?? []);
        sort($properties);
        requireConsumer($properties === ['description', 'menu', 'name'], 'menu location schema drift');
        $collectionArgs = array_keys($collectionOptions['endpoints'][0]['args'] ?? []);
        $itemArgs = array_keys($itemOptions['endpoints'][0]['args'] ?? []);
        sort($collectionArgs);
        sort($itemArgs);
        requireConsumer(
            ($collectionOptions['endpoints'][0]['methods'] ?? null) === ['GET']
            && ($itemOptions['endpoints'][0]['methods'] ?? null) === ['GET']
            && $collectionArgs === ['context']
            && $itemArgs === ['context', 'location'],
            'menu location methods or arguments drift',
        );
        $typed = $locations->list('edit');
        $raw = independentContentRead($url, 'joowp13_admin', $password, 'menu-locations', query: ['context' => 'edit']);
        requireConsumer(array_keys($typed) === array_keys($raw), 'menu location collection keys mismatch');
        requireConsumer(isset($typed[$slug]), 'primary menu location missing');
        requireConsumer(isset($typed['footer.links']), 'dotted menu location missing');
        requireConsumer(
            $typed[$slug]->name === $slug
            && $typed[$slug]->menu === $menuId
            && $typed[$slug]->description === 'JOO WordPress SDK fixture primary menu'
            && $typed['footer.links']->name === 'footer.links'
            && ($raw[$slug]['menu'] ?? null) === $menuId,
            'menu location collection mismatch',
        );
        $item = $locations->get($slug, 'edit');
        $rawItem = independentContentRead($url, 'joowp13_admin', $password, 'menu-locations', $slug,
            ['context' => 'edit']);
        requireConsumer(
            $item->name === $slug
            && $item->menu === $menuId
            && ($rawItem['menu'] ?? null) === $menuId,
            'menu location item mismatch',
        );
        requireConsumer(
            $locations->get($slug, fields: 'description')->name === $slug,
            'menu location sparse item identity mismatch',
        );
        try {
            $subscriber->menuLocations()->list();
            throw new RuntimeException('consumer: subscriber read protected menu locations');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden',
                'menu location permission category');
        }
        try {
            $locations->get('joowp_sdk_missing');
            throw new RuntimeException('consumer: missing menu location succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing',
                'menu location missing category');
        }
    } finally {
        if ($menuId !== null) {
            $menus->delete($menuId);
        }
    }
}
