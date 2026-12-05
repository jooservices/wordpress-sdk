<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @param list<string> $methods
 *  @param array<string, list<string>> $argsByMethod
 *  @param list<string> $fields
 */
function checkSyncedHistoryOptions(
    SiteClient $admin,
    string $route,
    array $methods,
    array $argsByMethod,
    array $fields,
): void {
    $options = json_decode($admin->request('OPTIONS', $route)->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options), 'synced history OPTIONS missing: ' . $route);
    $actualMethods = $options['methods'] ?? [];
    sort($actualMethods);
    sort($methods);
    requireConsumer($actualMethods === $methods, 'synced history methods drift: ' . $route);
    $actualFields = array_keys($options['schema']['properties'] ?? []);
    sort($actualFields);
    sort($fields);
    requireConsumer($actualFields === $fields, 'synced history schema drift: ' . $route);
    $actualArgs = [];
    foreach ($options['endpoints'] ?? [] as $endpoint) {
        foreach ($endpoint['methods'] ?? [] as $method) {
            $actualArgs[$method] = array_keys($endpoint['args'] ?? []);
            sort($actualArgs[$method]);
        }
    }
    foreach ($argsByMethod as $method => $expected) {
        sort($expected);
        requireConsumer(($actualArgs[$method] ?? null) === $expected, 'synced history args drift: ' . $route . ':' . $method);
    }
}

function verifySyncedBlockHistory(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $revisionFields = [
        'author', 'content', 'date', 'date_gmt', 'excerpt', 'guid', 'id', 'meta',
        'modified', 'modified_gmt', 'parent', 'slug', 'title',
    ];
    $autosaveFields = [...$revisionFields, 'preview_link'];
    $writeArgs = [
        'content', 'date', 'date_gmt', 'excerpt', 'meta', 'parent', 'password',
        'slug', 'status', 'template', 'title', 'wp_pattern_category',
    ];
    checkSyncedHistoryOptions($admin, 'wp/v2/blocks/1/autosaves', ['GET', 'POST'], [
        'GET' => ['context', 'parent'], 'POST' => $writeArgs,
    ], $autosaveFields);
    checkSyncedHistoryOptions($admin, 'wp/v2/blocks/1/autosaves/1', ['GET'], [
        'GET' => ['context', 'id', 'parent'],
    ], $autosaveFields);
    checkSyncedHistoryOptions($admin, 'wp/v2/blocks/1/revisions', ['GET'], [
        'GET' => ['context', 'exclude', 'include', 'offset', 'order', 'orderby',
            'page', 'parent', 'per_page', 'search'],
    ], $revisionFields);
    checkSyncedHistoryOptions($admin, 'wp/v2/blocks/1/revisions/1', ['GET', 'DELETE'], [
        'GET' => ['context', 'id', 'parent'], 'DELETE' => ['force', 'id', 'parent'],
    ], $revisionFields);

    $first = '<!-- wp:paragraph --><p>JOOWP-162 Tiếng Việt <strong>đầu</strong></p><!-- /wp:paragraph -->';
    $saved = '<!-- wp:paragraph --><p>JOOWP-162 Tiếng Việt <strong>đã lưu</strong></p><!-- /wp:paragraph -->';
    $working = '<!-- wp:paragraph --><p>JOOWP-162 Tiếng Việt <em>bản nháp</em></p><!-- /wp:paragraph -->';
    $blockId = null;
    $failure = null;
    try {
        $block = $admin->syncedBlocks()->create(new ContentWrite(
            title: 'JOOWP-162 history', content: $first, status: 'publish',
        ));
        $blockId = $block->id;
        $blocks = $admin->syncedBlocks();
        $blocks->update($blockId, new ContentWrite(content: $saved));
        requireConsumer($blocks->get($blockId, 'edit')->content?->raw === $saved, 'synced history parent write lost markup');

        $revisions = $blocks->revisions($blockId);
        $history = $revisions->list(['context' => 'edit']);
        $revision = $history->items[0] ?? null;
        requireConsumer($revision !== null && $revision->parent === $blockId, 'synced block revision list missing');
        $revisionRead = $revisions->get($revision->id, 'edit');
        $revisionRaw = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword,
            'blocks/' . $blockId . '/revisions', $revision->id, ['context' => 'edit'],
        );
        requireConsumer(
            is_string($revisionRead->content?->raw)
            && str_contains($revisionRead->content->raw, '<!-- wp:paragraph -->')
            && str_contains($revisionRead->content->raw, 'Tiếng Việt')
            && $revisionRead->content->raw === ($revisionRaw['content']['raw'] ?? null),
            'synced block revision raw markup mismatch',
        );

        $autosaves = $blocks->autosaves($blockId);
        $autosave = $autosaves->create(new ContentWrite(content: $working));
        requireConsumer($autosave->parent === $blockId && $autosave->content?->raw === $working, 'synced block autosave create failed');
        $autosaveList = $autosaves->list(['context' => 'edit']);
        requireConsumer(count($autosaveList->items) >= 1, 'synced block autosave list empty');
        $autosaveRead = $autosaves->get($autosave->id, 'edit');
        $autosaveRaw = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword,
            'blocks/' . $blockId . '/autosaves', $autosave->id, ['context' => 'edit'],
        );
        requireConsumer(
            $autosaveRead->content?->raw === $working
            && ($autosaveRaw['content']['raw'] ?? null) === $working,
            'synced block autosave raw markup mismatch',
        );
        $wrongAutosaveId = $autosave->id + 1000000;
        $wrongRaw = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword,
            'blocks/' . $blockId . '/autosaves', $wrongAutosaveId, ['context' => 'edit'],
        );
        requireConsumer(($wrongRaw['id'] ?? null) === $autosave->id,
            'WordPress synced block autosave ID behavior changed');
        try {
            $autosaves->get($wrongAutosaveId, 'edit');
            throw new RuntimeException('consumer: mismatched synced block autosave ID was returned');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing',
                'synced block autosave ID mismatch category');
        }
        $parentRaw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'blocks', $blockId, ['context' => 'edit']);
        requireConsumer(($parentRaw['content']['raw'] ?? null) === $saved, 'autosave changed published synced block');

        foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$site, $code]) {
            try {
                $site->syncedBlocks()->autosaves($blockId)->create(new ContentWrite(content: $working));
                throw new RuntimeException('consumer: lower-role synced block autosave succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'synced history permission category mismatch');
            }
        }
        try {
            $autosaves->create(new ContentWrite(content: ['raw' => false]));
            throw new RuntimeException('consumer: invalid synced block autosave accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.request.invalid', 'synced history invalid input category');
        }

        $deleted = $revisions->delete($revision->id);
        requireConsumer($deleted->deleted && $deleted->previous->id === $revision->id, 'synced block revision delete failed');
        independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword,
            'blocks/' . $blockId . '/revisions', $revision->id, expectedStatus: 404,
        );
        try {
            $revisions->get($revision->id, 'edit');
            throw new RuntimeException('consumer: deleted synced block revision still readable');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'synced history missing category');
        }
    } catch (Throwable $error) {
        $failure = $error;
    }
    if (is_int($blockId)) {
        try {
            $admin->syncedBlocks()->delete($blockId, force: true);
        } catch (Throwable $error) {
            if ($failure === null) {
                $failure = $error;
            } else {
                fwrite(STDERR, "consumer: synced-block history cleanup also failed\n");
            }
        }
    }
    if ($failure !== null) {
        throw $failure;
    }
}
