<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ThemeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<array-key, mixed> */
function independentThemeRead(string $siteUrl, string $password, string $path, array $query = []): array
{
    $target = $siteUrl . '/wp-json/wp/v2/themes' . $path;
    if ($query !== []) {
        $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($target);
    requireConsumer($handle !== false, 'independent theme client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent theme read failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent theme response invalid');
    return $data;
}

function verifyThemesRead(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $expectedFields = [
        'author', 'author_uri', 'default_template_part_areas', 'default_template_types',
        'description', 'is_block_theme', 'name', 'requires_php', 'requires_wp',
        'screenshot', 'status', 'stylesheet', 'stylesheet_uri', 'tags', 'template',
        'template_uri', 'textdomain', 'theme_supports', 'theme_uri', 'version',
    ];
    foreach (['wp/v2/themes' => ['status'], 'wp/v2/themes/twentytwentysix' => ['stylesheet']] as $route => $expectedArgs) {
        $options = json_decode($admin->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($options), 'theme OPTIONS missing');
        $schema = array_keys($options['schema']['properties'] ?? []);
        sort($schema);
        requireConsumer($schema === $expectedFields, 'theme field schema drift');
        $getArgs = null;
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
                $getArgs = array_keys($endpoint['args'] ?? []);
                break;
            }
        }
        requireConsumer($getArgs === $expectedArgs, 'theme GET arguments drift');
    }

    $records = $admin->themes()->list();
    $raw = independentThemeRead($siteUrl, $password, '');
    requireConsumer($records !== [] && count($records) === count($raw), 'theme collection mismatch');
    foreach ($records as $index => $record) {
        requireConsumer($record instanceof ThemeRecord, 'theme collection is not typed');
        requireConsumer($record->stylesheet === ($raw[$index]['stylesheet'] ?? null), 'theme stylesheet mismatch');
        requireConsumer($record->status === ($raw[$index]['status'] ?? null), 'theme status mismatch');
        requireConsumer($record->name?->raw === ($raw[$index]['name']['raw'] ?? null), 'theme name mismatch');
        requireConsumer($record->description?->rendered === ($raw[$index]['description']['rendered'] ?? null), 'theme description mismatch');
        requireConsumer($record->tags === ($raw[$index]['tags'] ?? null), 'theme tags mismatch');
        requireConsumer($record->themeSupports === ($raw[$index]['theme_supports'] ?? null), 'theme supports mismatch');
        requireConsumer($record->defaultTemplateTypes === ($raw[$index]['default_template_types'] ?? null), 'theme template types mismatch');
        requireConsumer($record->defaultTemplatePartAreas === ($raw[$index]['default_template_part_areas'] ?? null), 'theme template areas mismatch');
    }

    $active = $admin->themes()->list(['status' => ['active']]);
    $rawActive = independentThemeRead($siteUrl, $password, '', ['status' => ['active']]);
    requireConsumer(count($active) === 1 && count($rawActive) === 1, 'active theme filter count mismatch');
    requireConsumer($active[0]->status === 'active' && $active[0]->stylesheet === $rawActive[0]['stylesheet'], 'active theme filter mismatch');
    $first = $active[0];
    $item = $admin->themes()->get($first->stylesheet);
    $rawItem = independentThemeRead($siteUrl, $password, '/' . rawurlencode($first->stylesheet));
    requireConsumer($item->stylesheet === $rawItem['stylesheet'] && $item->version === $rawItem['version'], 'theme item mismatch');
    $sparse = $admin->themes()->get($first->stylesheet, ['_fields' => 'stylesheet,status']);
    $rawSparse = independentThemeRead($siteUrl, $password, '/' . rawurlencode($first->stylesheet), ['_fields' => 'stylesheet,status']);
    requireConsumer($sparse->stylesheet === $rawSparse['stylesheet'] && $sparse->status === $rawSparse['status'], 'theme sparse item mismatch');
    requireConsumer($sparse->name === null && $sparse->version === null, 'theme sparse item has unexpected fields');

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        foreach ([
            static fn() => $client->themes()->list(),
            static fn() => $client->themes()->list(['status' => ['active']]),
            static fn() => $client->themes()->get($first->stylesheet),
        ] as $action) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role theme read succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'theme permission category mismatch');
            }
        }
    }
    try {
        $admin->themes()->get('joowp-missing');
        throw new RuntimeException('consumer: missing theme read succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing theme category mismatch');
    }
}
