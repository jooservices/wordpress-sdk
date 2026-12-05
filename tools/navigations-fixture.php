<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyNavigations(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $base = $siteUrl . '/wp-json/wp/v2/navigation';
    $options = static function (string $path) use ($base, $adminPassword): array {
        $handle = curl_init($base . $path);
        requireConsumer($handle !== false, 'navigation OPTIONS HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'OPTIONS',
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body) && $status === 200, 'navigation OPTIONS failed');
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($data), 'navigation OPTIONS malformed');
        return $data;
    };
    $collection = $options('');
    $item = $options('/1');
    foreach ([
        [$collection, [['GET'], ['POST']]],
        [$item, [['GET'], ['POST', 'PUT', 'PATCH'], ['DELETE']]],
    ] as [$document, $expected]) {
        $methods = array_map(static fn(array $endpoint): array => $endpoint['methods'], $document['endpoints'] ?? []);
        requireConsumer($methods === $expected, 'navigation OPTIONS method contract drifted');
        requireConsumer(
            isset($document['schema']['properties']['content'], $document['schema']['properties']['title']),
            'navigation OPTIONS schema drifted',
        );
    }
    requireConsumer(
        isset($collection['endpoints'][0]['args']['page'], $collection['endpoints'][0]['args']['per_page']),
        'navigation collection pagination arguments missing',
    );
    requireConsumer(
        isset($item['endpoints'][2]['args']['force']),
        'navigation delete force argument missing',
    );

    $client = $admin->navigations();
    $id = null;
    $first = '<!-- wp:navigation-link {"label":"Ví dụ","url":"https://example.org"} /-->';
    $second = '<!-- wp:navigation-link {"label":"Đã sửa","url":"https://example.org/updated"} /-->';
    try {
        $created = $client->create(new ContentWrite(title: 'SDK Navigation', content: $first, status: 'draft'));
        $id = $created->id;
        requireConsumer($created->type === 'wp_navigation' && $created->content?->raw === $first, 'navigation create changed markup');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'navigation', $id, ['context' => 'edit']);
        requireConsumer(($raw['content']['raw'] ?? null) === $first, 'navigation persisted markup changed');
        requireConsumer($client->get($id, 'edit')->content?->raw === $raw['content']['raw'], 'navigation detail mismatch');

        $listed = $client->list(['context' => 'edit', 'status' => 'draft', 'include' => [$id], 'per_page' => 1]);
        requireConsumer($listed->total === 1 && $listed->items[0]->id === $id, 'navigation list/pagination failed');
        requireConsumer($listed->items[0]->content?->raw === $first, 'navigation list lost markup');

        $updated = $client->update($id, new ContentWrite(content: $second));
        requireConsumer($updated->content?->raw === $second, 'navigation POST update changed markup');
        $replaced = $client->replace($id, new ContentWrite(title: 'Replaced navigation'));
        requireConsumer($replaced->title?->raw === 'Replaced navigation', 'navigation PUT update failed');
        $patched = $client->patch($id, new ContentWrite(title: 'Patched navigation'));
        requireConsumer($patched->title?->raw === 'Patched navigation', 'navigation PATCH update failed');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'navigation', $id, ['context' => 'edit']);
        requireConsumer(($raw['content']['raw'] ?? null) === $second, 'navigation update was not persisted');
        requireConsumer(($raw['title']['raw'] ?? null) === 'Patched navigation', 'navigation patch was not persisted');

        foreach ([
            [static fn() => $subscriber->navigations()->create(new ContentWrite(title: 'Forbidden')), 'wordpresssdk.auth.forbidden'],
            [static fn() => $anonymous->navigations()->create(new ContentWrite(title: 'Forbidden')), 'wordpresssdk.auth.unauthorized'],
            [static fn() => $client->get(999999), 'wordpresssdk.resource.missing'],
        ] as [$action, $code]) {
            try {
                $action();
                throw new RuntimeException('consumer: navigation forbidden or missing call succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'navigation error category mismatch');
            }
        }

        $deleted = $client->delete($id, force: true);
        requireConsumer($deleted->permanent && $deleted->record->id === $id, 'navigation permanent delete failed');
        $id = null;
    } finally {
        if ($id !== null) {
            $client->delete($id, force: true);
        }
    }
}
