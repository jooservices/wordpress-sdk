<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyTemplateReads(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $raw = static function (string $method, string $route) use ($siteUrl, $password): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $route);
        requireConsumer($handle !== false, 'independent template client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent template HTTP failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    foreach ([
        ['templates', 'wp_template', 'templates'],
        ['templateParts', 'wp_template_part', 'template-parts'],
    ] as [$method, $type, $route]) {
        $collection = $route . '?context=edit';
        [$status, $options] = $raw('OPTIONS', $route);
        requireConsumer($status === 200 && is_array($options), 'template collection OPTIONS failed');
        $get = null;
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            if (in_array('GET', $endpoint['methods'] ?? [], true)) {
                $get = array_keys($endpoint['args'] ?? []);
                break;
            }
        }
        if (is_array($get)) {
            sort($get);
        }
        requireConsumer($get === ['area', 'context', 'post_type', 'wp_id'], 'template collection GET args drift');
        requireConsumer(isset($options['schema']['properties']['id']), 'template item schema missing');

        $items = $admin->$method()->list(['context' => 'edit']);
        [$status, $rawItems] = $raw('GET', $collection);
        requireConsumer($status === 200 && is_array($rawItems) && array_is_list($rawItems), 'template collection REST failed');
        requireConsumer(count($items) === count($rawItems) && $items !== [], 'template collection count mismatch');
        foreach ($items as $index => $record) {
            requireConsumer($record instanceof TemplateRecord, 'template record not typed');
            requireConsumer($record->data === $rawItems[$index], 'template collection data changed');
            requireConsumer($record->type === $type && $record->id === $rawItems[$index]['id'], 'template identity changed');
            requireConsumer($record->content?->raw === ($rawItems[$index]['content']['raw'] ?? null), 'template content formatting changed');
        }

        $id = $items[0]->id;
        requireConsumer(str_contains($id, '//'), 'block-theme template ID does not contain expected separator');
        $itemRoute = $route . '/' . $id;
        [$status, $itemOptions] = $raw('OPTIONS', $itemRoute);
        requireConsumer($status === 200 && is_array($itemOptions), 'template item OPTIONS failed');
        $itemGet = null;
        foreach ($itemOptions['endpoints'] ?? [] as $endpoint) {
            if (in_array('GET', $endpoint['methods'] ?? [], true)) {
                $itemGet = array_keys($endpoint['args'] ?? []);
                break;
            }
        }
        if (is_array($itemGet)) {
            sort($itemGet);
        }
        requireConsumer($itemGet === ['context', 'id'], 'template item GET args drift');
        $item = $admin->$method()->get($id, ['context' => 'edit']);
        [$status, $rawItem] = $raw('GET', $itemRoute . '?context=edit');
        requireConsumer($status === 200 && is_array($rawItem) && $item->data === $rawItem, 'template item changed');
        requireConsumer($item->content?->raw === ($rawItem['content']['raw'] ?? null), 'template item markup changed');
        requireConsumer(str_contains($item->content?->raw ?? '', '<!-- wp:'), 'stock template block markup missing');
        requireConsumer($item->title?->raw === ($rawItem['title']['raw'] ?? null), 'template title changed');

        $projected = $admin->$method()->get($id, ['_fields' => 'id,type,content']);
        requireConsumer($projected->id === $id && $projected->content?->raw === $item->content?->raw, 'template projection changed');
        foreach ([$subscriber, $anonymous] as $client) {
            foreach ([
                static fn() => $client->$method()->list(),
                static fn() => $client->$method()->get($id),
            ] as $action) {
                try {
                    $action();
                    throw new RuntimeException('consumer: lower-role template read succeeded');
                } catch (WordPressSdkException $error) {
                    requireConsumer(in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true), 'template permission category mismatch');
                }
            }
        }
        $missing = explode('//', $id, 2)[0] . '//joowp-missing';
        try {
            $admin->$method()->get($missing);
            throw new RuntimeException('consumer: missing template read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing template category mismatch');
        }
    }
}
