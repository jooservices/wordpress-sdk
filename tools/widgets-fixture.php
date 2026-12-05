<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\WidgetWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed Composer consumer checks seven widget operations against direct REST reads. */
function verifyWidgets(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $url,
    string $password,
): void {
    $collection = json_decode($admin->request('OPTIONS', 'wp/v2/widgets')->body, true, 512, JSON_THROW_ON_ERROR);
    $item = json_decode($admin->request('OPTIONS', 'wp/v2/widgets/block-2')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($collection) && is_array($item), 'widget OPTIONS malformed');
    $fields = array_keys($collection['schema']['properties'] ?? []);
    sort($fields);
    requireConsumer(
        $fields === ['form_data', 'id', 'id_base', 'instance', 'rendered', 'rendered_form', 'sidebar'],
        'widget response schema changed',
    );
    $expected = [
        ['GET', ['context', 'sidebar']],
        ['POST', ['form_data', 'id', 'id_base', 'instance', 'sidebar']],
    ];
    foreach ($collection['endpoints'] ?? [] as $index => $endpoint) {
        $args = array_keys($endpoint['args'] ?? []);
        sort($args);
        requireConsumer(($endpoint['methods'] ?? null) === [$expected[$index][0]] && $args === $expected[$index][1], 'widget collection OPTIONS changed');
    }
    requireConsumer(count($collection['endpoints'] ?? []) === 2, 'widget collection methods changed');
    $itemMethods = [];
    foreach ($item['endpoints'] ?? [] as $endpoint) {
        $args = array_keys($endpoint['args'] ?? []);
        sort($args);
        foreach ($endpoint['methods'] ?? [] as $method) {
            $required = match ($method) {
                'GET' => ['context'],
                'DELETE' => ['force'],
                default => ['form_data', 'id', 'id_base', 'instance', 'sidebar'],
            };
            requireConsumer($args === $required, 'widget ' . $method . ' arguments changed');
            $itemMethods[] = $method;
        }
    }
    sort($itemMethods);
    requireConsumer($itemMethods === ['DELETE', 'GET', 'PATCH', 'POST', 'PUT'], 'widget item methods changed');

    $widgets = $admin->widgets();
    $id = null;
    try {
        $markup = '<p>Đầu tiên <strong>đúng</strong></p>';
        $created = $widgets->create(WidgetWrite::raw('text', 'wp_inactive_widgets', [
            'title' => 'JOOWP-180', 'text' => $markup,
        ]));
        $id = $created->id;
        requireConsumer(is_string($id) && $created->idBase === 'text' && $created->sidebar === 'wp_inactive_widgets', 'widget creation mismatch');
        $read = independentContentRead($url, 'joowp13_admin', $password, 'widgets', $id, ['context' => 'edit']);
        requireConsumer(($read['instance']['raw']['text'] ?? null) === $markup, 'widget create formatting lost');
        $filtered = $widgets->list(['sidebar' => 'wp_inactive_widgets']);
        requireConsumer(in_array($id, array_map(static fn($widget): ?string => $widget->id, $filtered), true), 'widget sidebar filter missed created item');
        $sparse = $widgets->get($id, ['_fields' => 'sidebar']);
        requireConsumer($sparse->id === $id && $sparse->sidebar === 'wp_inactive_widgets' && $sparse->instance === null, 'widget sparse response mismatch');

        foreach (['update', 'replace', 'patch'] as $method) {
            $markup = '<p>' . $method . ' <strong>đúng</strong></p>';
            $saved = $widgets->{$method}($id, new WidgetWrite(instance: [
                'raw' => ['title' => 'JOOWP-180', 'text' => $markup],
            ]));
            $read = independentContentRead($url, 'joowp13_admin', $password, 'widgets', $id, ['context' => 'edit']);
            requireConsumer(
                $saved->id === $id && ($read['instance']['raw']['text'] ?? null) === $markup,
                'widget ' . $method . ' formatting lost',
            );
        }
        $number = substr($id, strrpos($id, '-') + 1);
        $markup = '<p>form_data <em>đúng</em></p>';
        $formData = http_build_query([
            'widget-text[' . $number . '][title]' => 'JOOWP-180',
            'widget-text[' . $number . '][text]' => $markup,
        ], '', '&', PHP_QUERY_RFC3986);
        $widgets->update($id, new WidgetWrite(formData: $formData));
        $read = independentContentRead($url, 'joowp13_admin', $password, 'widgets', $id, ['context' => 'edit']);
        requireConsumer(($read['instance']['raw']['text'] ?? null) === $markup, 'widget form_data formatting lost');
        requireConsumer($widgets->get($id)->rendered === '', 'inactive widget unexpectedly rendered');
        $preview = $admin->widgetTypes()->render('text', $read['instance']);
        requireConsumer(str_contains($preview->preview, $markup), 'widget saved instance preview lost formatting');

        foreach ([[$anonymous, 'wordpresssdk.auth.unauthorized'], [$subscriber, 'wordpresssdk.auth.forbidden']] as [$denied, $code]) {
            foreach ([
                static fn() => $denied->widgets()->list(),
                static fn() => $denied->widgets()->get($id),
                static fn() => $denied->widgets()->create(WidgetWrite::raw('text', 'wp_inactive_widgets', ['title' => 'Denied'])),
                static fn() => $denied->widgets()->update($id, new WidgetWrite(sidebar: 'wp_inactive_widgets')),
                static fn() => $denied->widgets()->delete($id),
            ] as $operation) {
                try {
                    $operation();
                    throw new RuntimeException('consumer: restricted widget operation succeeded');
                } catch (WordPressSdkException $error) {
                    requireConsumer($error->errorCode() === $code, 'widget permission category changed');
                }
            }
        }
        try {
            $widgets->get('missing-widget-999999');
            throw new RuntimeException('consumer: missing widget succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'widget missing category changed');
        }
        $deactivated = $widgets->delete($id, false);
        requireConsumer(! $deactivated->deleted && $deactivated->record->id === $id, 'widget nonforced delete contract changed');
        $deleted = $widgets->delete($id);
        requireConsumer($deleted->deleted && $deleted->record->id === $id, 'widget forced delete contract changed');
        $id = null;
        independentContentRead($url, 'joowp13_admin', $password, 'widgets', $deleted->record->id, expectedStatus: 404);
    } finally {
        if ($id !== null) {
            $widgets->delete($id);
        }
    }
}
