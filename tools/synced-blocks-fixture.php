<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifySyncedBlocks(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $collection = json_decode($admin->request('OPTIONS', 'wp/v2/blocks')->body, true, 512, JSON_THROW_ON_ERROR);
    $item = json_decode($admin->request('OPTIONS', 'wp/v2/blocks/1')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($collection) && is_array($item), 'synced block OPTIONS missing');
    $collectionMethods = $collection['methods'] ?? [];
    $itemMethods = $item['methods'] ?? [];
    sort($collectionMethods);
    sort($itemMethods);
    requireConsumer($collectionMethods === ['GET', 'POST'], 'synced block collection methods drift');
    requireConsumer($itemMethods === ['DELETE', 'GET', 'PATCH', 'POST', 'PUT'], 'synced block item methods drift');
    $fields = array_keys($item['schema']['properties'] ?? []);
    sort($fields);
    requireConsumer($fields === [
        'content', 'date', 'date_gmt', 'excerpt', 'guid', 'id', 'link', 'meta', 'modified',
        'modified_gmt', 'password', 'slug', 'status', 'template', 'title', 'type', 'wp_pattern_category',
    ], 'synced block schema drift');
    $args = [];
    foreach ($collection['endpoints'] ?? [] as $endpoint) {
        foreach ($endpoint['methods'] ?? [] as $method) {
            $args[$method] = array_keys($endpoint['args'] ?? []);
            sort($args[$method]);
        }
    }
    requireConsumer(in_array('content', $args['POST'] ?? [], true), 'synced block create content argument missing');
    requireConsumer(in_array('wp_pattern_category', $args['POST'] ?? [], true), 'synced block category argument missing');
    requireConsumer(in_array('search_semantics', $args['GET'] ?? [], true), 'synced block collection filter missing');

    $markup = '<!-- wp:paragraph --><p>JOOWP-161 Tiếng Việt <strong>đậm</strong></p><!-- /wp:paragraph -->';
    $blockId = null;
    $postId = null;
    $failure = null;
    try {
        $block = $admin->syncedBlocks()->create(new ContentWrite(
            title: 'JOOWP-161 reusable', content: $markup, status: 'publish',
        ));
        $blockId = $block->id;
        requireConsumer($block->type === 'wp_block', 'synced block type mismatch');
        requireConsumer($block->content?->raw === $markup, 'synced block create lost raw markup');
        requireConsumer($block->content?->rendered === null, 'synced block unexpectedly rendered without parent');

        $read = $admin->syncedBlocks()->get($blockId, 'edit');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'blocks', $blockId, ['context' => 'edit']);
        requireConsumer($read->content?->raw === $markup, 'synced block edit read lost raw markup');
        requireConsumer(($raw['content']['raw'] ?? null) === $read->content?->raw, 'synced block independent read mismatch');
        requireConsumer($read->title?->rendered === null && $read->content?->rendered === null, 'synced block rendered field contract drift');
        requireConsumer(
            array_key_exists('wp_pattern_sync_status', $read->additional)
            && $read->additional['wp_pattern_sync_status'] === ($raw['wp_pattern_sync_status'] ?? null),
            'synced block registered extra field mismatch',
        );
        $listed = $admin->syncedBlocks()->list(['include' => [$blockId], 'context' => 'edit']);
        $paged = $admin->syncedBlocks()->page(['include' => [$blockId], 'context' => 'edit'], 1);
        requireConsumer(count($listed->items) === 1 && $listed->items[0]->id === $blockId, 'synced block list missing record');
        requireConsumer(count($paged->items) === 1 && $paged->items[0]->id === $blockId, 'synced block page missing record');

        foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $method => $httpMethod) {
            $markup = '<!-- wp:paragraph --><p>' . $httpMethod . ' Tiếng Việt <strong>đậm</strong></p><!-- /wp:paragraph -->';
            $updated = $admin->syncedBlocks()->{$method}($blockId, new ContentWrite(content: $markup));
            requireConsumer($updated->content?->raw === $markup, 'synced block ' . $httpMethod . ' lost raw markup');
            $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'blocks', $blockId, ['context' => 'edit']);
            requireConsumer(($raw['content']['raw'] ?? null) === $markup, 'synced block ' . $httpMethod . ' independent mismatch');
        }

        $reference = '<!-- wp:block {"ref":' . $blockId . '} /-->';
        $post = $admin->posts()->create(new ContentWrite(
            title: 'JOOWP-161 public reference', content: $reference, status: 'publish',
        ));
        $postId = $post->id;
        requireConsumer($admin->posts()->get($postId, 'edit')->content?->raw === $reference, 'parent post lost block reference');
        requireConsumer(is_string($post->link), 'synced block public post has no URL');
        $html = independentPublicHtml($siteUrl, $post->link);
        requireConsumer(str_contains($html, 'PATCH Tiếng Việt <strong>đậm</strong>'), 'synced block public rendering lost formatting');

        foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$site, $code]) {
            try {
                $site->syncedBlocks()->create(new ContentWrite(title: 'Must not create', content: $markup));
                throw new RuntimeException('consumer: lower-role synced block created');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'synced block permission category mismatch');
            }
        }
        try {
            $admin->syncedBlocks()->patch($blockId, new ContentWrite(status: 'invalid-sdk-status'));
            throw new RuntimeException('consumer: invalid synced block status accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'synced block validation category mismatch');
        }

        $admin->posts()->delete($postId, force: true);
        $postId = null;
        requireConsumer($admin->syncedBlocks()->delete($blockId, force: true)->permanent, 'synced block not permanently deleted');
        try {
            $admin->syncedBlocks()->get($blockId, 'edit');
            throw new RuntimeException('consumer: deleted synced block still readable');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'deleted synced block read category');
        }
        $blockId = null;
    } catch (Throwable $error) {
        $failure = $error;
    }
    if (is_int($postId)) {
        try {
            $admin->posts()->delete($postId, force: true);
        } catch (Throwable $error) {
            if ($failure === null) {
                $failure = $error;
            } else {
                fwrite(STDERR, "consumer: synced-block post cleanup also failed\n");
            }
        }
    }
    if (is_int($blockId)) {
        try {
            $admin->syncedBlocks()->delete($blockId, force: true);
        } catch (Throwable $error) {
            if ($failure === null) {
                $failure = $error;
            } else {
                fwrite(STDERR, "consumer: synced-block resource cleanup also failed\n");
            }
        }
    }
    if ($failure !== null) {
        throw $failure;
    }
}
