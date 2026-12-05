<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\PluginRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentPluginRead(string $siteUrl, string $password, string $path, array $query = []): array
{
    $target = $siteUrl . '/wp-json/wp/v2/plugins' . $path;
    if ($query !== []) {
        $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent plugin client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent plugin read failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent plugin response invalid');
    return $data;
}

/** Verify the installed SDK plugin reads against live OPTIONS and raw REST. */
function verifyPluginsRead(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/plugins')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'plugin OPTIONS missing');
    $getArgs = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $getArgs = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    requireConsumer(is_array($getArgs), 'plugin collection GET not advertised');
    sort($getArgs);
    requireConsumer($getArgs === ['context', 'search', 'status'], 'plugin collection arguments drift');
    $schema = array_keys($options['schema']['properties'] ?? []);
    sort($schema);
    $expected = [
        'plugin', 'name', 'status', 'version', 'author', 'author_uri', 'plugin_uri',
        'textdomain', 'requires_wp', 'requires_php', 'network_only', 'description',
    ];
    sort($expected);
    requireConsumer($schema === $expected, 'plugin field schema drift');

    $records = $admin->plugins()->list(['context' => 'edit']);
    $raw = independentPluginRead($siteUrl, $password, '', ['context' => 'edit']);
    requireConsumer(count($records) === count($raw) && $records !== [], 'plugin collection mismatch');
    foreach ($records as $index => $record) {
        requireConsumer($record instanceof PluginRecord, 'plugin collection is not typed');
        requireConsumer($record->plugin === ($raw[$index]['plugin'] ?? null), 'plugin collection identity mismatch');
        requireConsumer($record->status === ($raw[$index]['status'] ?? null), 'plugin status mismatch');
        requireConsumer($record->name === ($raw[$index]['name'] ?? null), 'plugin name mismatch');
        requireConsumer($record->description?->raw === ($raw[$index]['description']['raw'] ?? null), 'plugin description raw mismatch');
        requireConsumer($record->description?->rendered === ($raw[$index]['description']['rendered'] ?? null), 'plugin description rendered mismatch');
    }

    $first = $records[0];
    $itemOptions = json_decode(
        $admin->request('OPTIONS', 'wp/v2/plugins/' . $first->plugin)->body,
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    $itemGetArgs = null;
    foreach ($itemOptions['endpoints'] ?? [] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $itemGetArgs = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    requireConsumer(is_array($itemGetArgs), 'plugin item GET not advertised');
    sort($itemGetArgs);
    requireConsumer($itemGetArgs === ['context', 'plugin'], 'plugin item arguments drift');
    $item = $admin->plugins()->get($first->plugin, 'edit');
    $rawItem = independentPluginRead($siteUrl, $password, '/' . $first->plugin, ['context' => 'edit']);
    requireConsumer($item->plugin === $rawItem['plugin'] && $item->status === $rawItem['status'], 'plugin item mismatch');
    requireConsumer($item->version === ($rawItem['version'] ?? null), 'plugin item version mismatch');
    requireConsumer($admin->plugins()->get($first->plugin, 'embed')->plugin === $first->plugin, 'plugin embed read failed');

    foreach (['active', 'inactive'] as $status) {
        $filter = ['status' => [$status]];
        $filtered = $admin->plugins()->list($filter);
        $rawFiltered = independentPluginRead($siteUrl, $password, '', $filter);
        requireConsumer(count($filtered) === count($rawFiltered), 'plugin status filter count mismatch');
        foreach ($filtered as $index => $record) {
            requireConsumer($record->status === $status, 'plugin status filter failed');
            requireConsumer($record->plugin === ($rawFiltered[$index]['plugin'] ?? null), 'plugin status filter identity mismatch');
        }
    }
    $search = ['search' => $first->name ?? $first->plugin];
    $found = $admin->plugins()->list($search);
    $rawFound = independentPluginRead($siteUrl, $password, '', $search);
    requireConsumer(count($found) === count($rawFound), 'plugin search count mismatch');
    requireConsumer($found !== [] && $found[0]->plugin === ($rawFound[0]['plugin'] ?? null), 'plugin search mismatch');

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        foreach ([static fn() => $client->plugins()->list(), static fn() => $client->plugins()->get($first->plugin)] as $action) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role plugin read succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'plugin permission category mismatch');
            }
        }
    }
    try {
        $admin->plugins()->get('joowp-missing');
        throw new RuntimeException('consumer: missing plugin read succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing plugin category mismatch');
    }
}
