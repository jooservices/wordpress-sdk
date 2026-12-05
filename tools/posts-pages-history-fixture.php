<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Verify the ten stock post/page revision and autosave read/create operations. */
function verifyPostsPagesHistory(
    SiteClient $admin,
    string $siteUrl,
    string $adminPassword,
    string $resource,
    int $parent,
    string $publishedMarkup,
): void {
    requireConsumer(in_array($resource, ['posts', 'pages'], true), 'invalid history resource');
    $base = $siteUrl . '/wp-json/wp/v2/' . $resource . '/' . $parent;
    foreach ([
        ['/revisions', ['GET']],
        ['/revisions/1', ['GET', 'DELETE']],
        ['/autosaves', ['GET', 'POST']],
        ['/autosaves/1', ['GET']],
    ] as [$suffix, $methods]) {
        $handle = curl_init($base . $suffix);
        requireConsumer($handle !== false, 'history OPTIONS HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'OPTIONS',
            CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body) && $status === 200, 'history OPTIONS failed');
        $options = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($options), 'history OPTIONS malformed');
        $advertised = [];
        foreach ($options['endpoints'] ?? [] as $endpoint) {
            requireConsumer(is_array($endpoint) && is_array($endpoint['methods'] ?? null), 'history OPTIONS endpoint malformed');
            array_push($advertised, ...$endpoint['methods']);
        }
        requireConsumer($advertised === $methods, 'history OPTIONS methods changed');
        requireConsumer(
            isset($options['schema']['properties']['id'], $options['schema']['properties']['parent']),
            'history OPTIONS schema changed',
        );
        requireConsumer(isset($options['endpoints'][0]['args']['context']), 'history OPTIONS context argument missing');
    }

    $content = $admin->{$resource}();
    $revisions = $content->revisions($parent);
    $revisionPage = $revisions->list(['context' => 'edit']);
    $revision = $revisionPage->items[0] ?? null;
    requireConsumer($revision !== null && $revision->parent === $parent, 'history revision list failed');
    $revisionGet = $revisions->get($revision->id, 'edit');
    requireConsumer($revisionGet->id === $revision->id && $revisionGet->parent === $parent, 'history revision detail failed');
    $rawRevision = independentContentRead(
        $siteUrl, 'joowp13_admin', $adminPassword,
        $resource . '/' . $parent . '/revisions', $revision->id, ['context' => 'edit'],
    );
    requireConsumer(
        ($rawRevision['id'] ?? null) === $revision->id
        && ($rawRevision['content']['raw'] ?? null) === $revisionGet->content?->raw,
        'independent revision read mismatched typed SDK',
    );

    $autosavedMarkup = '<!-- wp:paragraph --><p>JOOWP-175 Tiếng Việt <strong>autosave</strong></p><!-- /wp:paragraph -->';
    $autosaves = $content->autosaves($parent);
    $autosave = $autosaves->create(new ContentWrite(content: $autosavedMarkup));
    requireConsumer($autosave->parent === $parent && $autosave->content?->raw === $autosavedMarkup, 'history autosave create lost markup');
    $autosavePage = $autosaves->list(['context' => 'edit']);
    requireConsumer(
        count($autosavePage->items) > 0 && $autosavePage->items[0]->id === $autosave->id,
        'history autosave list failed',
    );
    $autosaveGet = $autosaves->get($autosave->id, 'edit');
    requireConsumer($autosaveGet->id === $autosave->id && $autosaveGet->content?->raw === $autosavedMarkup, 'history autosave detail failed');
    $rawAutosave = independentContentRead(
        $siteUrl, 'joowp13_admin', $adminPassword,
        $resource . '/' . $parent . '/autosaves', $autosave->id, ['context' => 'edit'],
    );
    requireConsumer(
        ($rawAutosave['parent'] ?? null) === $parent
        && ($rawAutosave['content']['raw'] ?? null) === $autosavedMarkup,
        'independent autosave read lost markup',
    );
    $published = independentContentRead(
        $siteUrl, 'joowp13_admin', $adminPassword, $resource, $parent, ['context' => 'edit'],
    );
    requireConsumer(($published['content']['raw'] ?? null) === $publishedMarkup, 'autosave changed published content');
    foreach ([$revisions, $autosaves] as $history) {
        try {
            $history->get(0);
            throw new RuntimeException('consumer: invalid history ID succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.request.invalid', 'invalid history ID category');
        }
    }
}
