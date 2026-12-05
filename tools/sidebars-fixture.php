<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\SidebarWrite;
use JOOservices\WordPressSdk\Dto\WidgetWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed Composer consumer verifies five stock sidebar identities independently. */
function verifySidebars(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $url,
    string $password,
): void {
    $collection = json_decode($admin->request('OPTIONS', 'wp/v2/sidebars')->body, true, 512, JSON_THROW_ON_ERROR);
    $item = json_decode(
        $admin->request('OPTIONS', 'wp/v2/sidebars/joowp_sdk_sidebar')->body,
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    requireConsumer(is_array($collection) && is_array($item), 'sidebar OPTIONS malformed');
    $fields = array_keys($collection['schema']['properties'] ?? []);
    sort($fields);
    requireConsumer($fields === [
        'after_title', 'after_widget', 'before_title', 'before_widget', 'class',
        'description', 'id', 'name', 'status', 'widgets',
    ], 'sidebar schema drift');
    $collectionArgs = array_keys($collection['endpoints'][0]['args'] ?? []);
    sort($collectionArgs);
    requireConsumer(
        ($collection['endpoints'][0]['methods'] ?? null) === ['GET']
        && count($collection['endpoints'] ?? []) === 1 && $collectionArgs === ['context'],
        'sidebar collection contract drift',
    );
    requireConsumer(count($item['endpoints'] ?? []) === 2, 'sidebar item endpoint count drift');
    $readArgs = array_keys($item['endpoints'][0]['args'] ?? []);
    $writeArgs = array_keys($item['endpoints'][1]['args'] ?? []);
    sort($readArgs);
    sort($writeArgs);
    requireConsumer(
        ($item['endpoints'][0]['methods'] ?? null) === ['GET'] && $readArgs === ['context', 'id']
        && ($item['endpoints'][1]['methods'] ?? null) === ['POST', 'PUT', 'PATCH']
        && $writeArgs === ['widgets'],
        'sidebar item contract drift',
    );

    $sidebars = $admin->sidebars();
    $widgets = $admin->widgets();
    $sidebarId = 'joowp_sdk_sidebar';
    $ids = [];
    $original = null;
    try {
        $markup = '<p>JOOWP-181 Tiếng Việt <strong>đúng định dạng</strong></p>';
        foreach (['first', 'second'] as $label) {
            $record = $widgets->create(WidgetWrite::raw('text', 'wp_inactive_widgets', [
                'title' => 'JOOWP-181 ' . $label, 'text' => $markup,
            ]));
            requireConsumer(is_string($record->id), 'sidebar widget creation omitted ID');
            $ids[] = $record->id;
        }
        $listed = $sidebars->list(['context' => 'edit']);
        $rawList = independentContentRead($url, 'joowp13_admin', $password, 'sidebars', query: ['context' => 'edit']);
        requireConsumer(count($listed) === count($rawList), 'sidebar list size mismatch');
        requireConsumer(
            in_array($sidebarId, array_map(static fn($sidebar): ?string => $sidebar->id, $listed), true),
            'fixture sidebar missing',
        );
        requireConsumer(
            in_array('footer.sidebar', array_map(static fn($sidebar): ?string => $sidebar->id, $listed), true),
            'dotted sidebar missing from collection',
        );
        $initial = $sidebars->get($sidebarId, ['context' => 'edit']);
        $original = $initial->widgets;
        requireConsumer(
            $initial->id === $sidebarId && $initial->name === 'JOO WordPress SDK fixture sidebar'
            && $initial->description === 'Disposable sidebar for the SDK consumer fixture.'
            && $initial->beforeWidget === '<section class="joowp-widget">'
            && $initial->afterWidget === '</section>'
            && $initial->beforeTitle === '<h2>' && $initial->afterTitle === '</h2>'
            && is_array($original)
            && count(array_filter($original, 'is_string')) === count($original),
            'sidebar typed fields mismatch',
        );
        requireConsumer(
            $sidebars->get($sidebarId, ['_fields' => 'name'])->id === $sidebarId
            && $sidebars->list(['_fields' => 'name'])[0]->id === null,
            'sidebar sparse response mismatch',
        );
        requireConsumer(
            $sidebars->list(['_fields' => 'unknown'])[0]->id === null,
            'sidebar empty sparse collection item was rejected',
        );
        foreach (
            [
            ['update', array_merge($original, $ids)],
            ['replace', array_merge($original, array_reverse($ids))],
            ['patch', array_merge($original, $ids)],
            ] as [$method, $orderedIds]
        ) {
            $saved = $sidebars->{$method}($sidebarId, new SidebarWrite($orderedIds));
            $read = independentContentRead(
                $url,
                'joowp13_admin',
                $password,
                'sidebars',
                $sidebarId,
                ['context' => 'edit'],
            );
            requireConsumer(
                $saved->id === $sidebarId && $saved->widgets === $orderedIds
                && ($read['widgets'] ?? null) === $orderedIds,
                'sidebar ' . $method . ' widget order changed',
            );
            foreach ($ids as $widgetId) {
                $widget = independentContentRead(
                    $url,
                    'joowp13_admin',
                    $password,
                    'widgets',
                    $widgetId,
                    ['context' => 'edit'],
                );
                requireConsumer(
                    ($widget['sidebar'] ?? null) === $sidebarId
                    && ($widget['instance']['raw']['text'] ?? null) === $markup,
                    'sidebar ' . $method . ' widget content changed',
                );
            }
        }
        $deniedClients = [
            [$anonymous, 'wordpresssdk.auth.unauthorized'],
            [$subscriber, 'wordpresssdk.auth.forbidden'],
        ];
        foreach ($deniedClients as [$denied, $code]) {
            foreach (
                [
                static fn() => $denied->sidebars()->list(),
                static fn() => $denied->sidebars()->get($sidebarId),
                static fn() => $denied->sidebars()->update($sidebarId, new SidebarWrite($ids)),
                ] as $operation
            ) {
                try {
                    $operation();
                    throw new RuntimeException('consumer: restricted sidebar operation succeeded');
                } catch (WordPressSdkException $error) {
                    requireConsumer($error->errorCode() === $code, 'sidebar permission category changed');
                }
            }
        }
        try {
            $sidebars->get('joowp_sdk_missing');
            throw new RuntimeException('consumer: missing sidebar succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer(
                $error->errorCode() === 'wordpresssdk.resource.missing',
                'sidebar missing category changed',
            );
        }
        $cleared = $sidebars->update($sidebarId, new SidebarWrite($original));
        requireConsumer($cleared->widgets === $original, 'sidebar widget removal failed');
        foreach ($ids as $widgetId) {
            $read = independentContentRead($url, 'joowp13_admin', $password, 'widgets', $widgetId);
            requireConsumer(
                ($read['sidebar'] ?? null) === 'wp_inactive_widgets',
                'omitted sidebar widget was not moved inactive',
            );
        }
    } finally {
        try {
            if ($original !== null) {
                $sidebars->update($sidebarId, new SidebarWrite($original));
            }
        } finally {
            foreach ($ids as $widgetId) {
                $widgets->delete($widgetId);
            }
        }
    }
}
