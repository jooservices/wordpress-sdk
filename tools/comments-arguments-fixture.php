<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Dto\CommentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Compare every advertised comment collection filter with independent REST. */
function verifyCommentListArguments(
    SiteClient $admin,
    string $siteUrl,
    string $adminPassword,
    int $postId,
    int $parentId,
    int $replyId,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/comments')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'comment OPTIONS missing');
    $advertised = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $advertised = $endpoint['args'] ?? null;
            break;
        }
    }
    requireConsumer(is_array($advertised), 'comment GET arguments missing');
    $me = $admin->read('wp/v2/users/me', ['context' => 'edit'])->data;
    requireConsumer(is_array($me) && is_int($me['id'] ?? null) && is_string($me['email'] ?? null), 'comment author missing');
    $cases = [
        'after' => ['after' => '2000-01-01T00:00:00'],
        'author' => ['author' => [$me['id']]],
        'author_email' => ['author_email' => $me['email']],
        'author_exclude' => ['author_exclude' => [$me['id']]],
        'before' => ['before' => '2100-01-01T00:00:00'],
        'context' => ['context' => 'embed'],
        'exclude' => ['exclude' => [$parentId]],
        'include' => ['include' => [$parentId]],
        'offset' => ['offset' => 1, 'orderby' => 'id', 'order' => 'asc'],
        'order' => ['order' => 'asc', 'orderby' => 'id'],
        'orderby' => ['orderby' => 'id'],
        'page' => ['page' => 1, 'per_page' => 1],
        'parent' => ['parent' => [$parentId]],
        'parent_exclude' => ['parent_exclude' => [$parentId]],
        'password' => ['password' => 'unused'],
        'per_page' => ['per_page' => 1],
        'post' => ['post' => [$postId]],
        'search' => ['search' => 'JOOWP-18'],
        'status' => ['status' => 'approve'],
        'type' => ['type' => 'comment'],
    ];
    $covered = array_keys($cases);
    $names = array_keys($advertised);
    sort($covered);
    sort($names);
    requireConsumer($covered === $names, 'comment GET advertised argument coverage mismatch');
    foreach ($cases as $argument => $filter) {
        $query = array_merge(['post' => [$postId], 'context' => 'edit', 'orderby' => 'id', 'order' => 'asc'], $filter);
        $typed = $admin->comments()->list($query);
        $independent = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword, 'comments', query: $query,
        );
        $typedIds = array_map(static fn($item): int => $item->id, $typed->items);
        $restIds = array_map(static fn($item): int => $item['id'], $independent);
        requireConsumer($typedIds === $restIds, 'comment GET ' . $argument . ' differs from REST');
        requireConsumer($typed->filters === $query, 'comment GET ' . $argument . ' lost filter');
        $expected = match ($argument) {
            'include', 'parent_exclude' => [$parentId],
            'exclude', 'parent' => [$replyId],
            'author_exclude' => [],
            default => null,
        };
        if ($expected !== null) {
            requireConsumer($typedIds === $expected, 'comment GET ' . $argument . ' wrong membership');
        }
    }
}

/** Exercise every advertised comment create field and match edit-context REST state. */
function verifyCommentWriteArguments(
    SiteClient $admin,
    string $siteUrl,
    string $adminPassword,
    int $postId,
    int $parentId,
): void {
    $collection = json_decode($admin->request('OPTIONS', 'wp/v2/comments')->body, true, 512, JSON_THROW_ON_ERROR);
    $item = json_decode($admin->request('OPTIONS', 'wp/v2/comments/' . $parentId)->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($collection) && is_array($item), 'comment write OPTIONS invalid');
    $createArgs = null;
    foreach ($collection['endpoints'] ?? [] as $endpoint) {
        if (is_array($endpoint) && in_array('POST', $endpoint['methods'] ?? [], true)) {
            $createArgs = $endpoint['args'] ?? null;
        }
    }
    requireConsumer(is_array($createArgs), 'comment POST arguments missing');
    $me = $admin->read('wp/v2/users/me', ['context' => 'edit'])->data;
    requireConsumer(
        is_array($me) && is_int($me['id'] ?? null) && is_string($me['email'] ?? null),
        'comment author identity missing',
    );
    $cases = [
        'author' => $me['id'],
        'author_email' => $me['email'],
        'author_ip' => '127.0.0.2',
        'author_name' => 'SDK Comment Author',
        'author_url' => 'https://example.test/comments',
        'author_user_agent' => 'JOOservices-SDK-Comment-Test',
        'content' => ['raw' => 'JOOWP-18 write argument'],
        'date' => '2020-01-02T03:04:05',
        'date_gmt' => '2020-01-02T03:04:05',
        'meta' => [],
        'parent' => $parentId,
        'post' => $postId,
        'status' => 'hold',
    ];
    $covered = array_keys($cases);
    $advertised = array_keys($createArgs);
    sort($covered);
    sort($advertised);
    requireConsumer($covered === $advertised, 'comment POST advertised argument coverage mismatch');
    foreach (['POST', 'PUT', 'PATCH'] as $method) {
        $itemArgs = null;
        foreach ($item['endpoints'] ?? [] as $endpoint) {
            if (is_array($endpoint) && in_array($method, $endpoint['methods'] ?? [], true)) {
                $itemArgs = $endpoint['args'] ?? null;
                break;
            }
        }
        requireConsumer(is_array($itemArgs), 'comment ' . $method . ' item arguments missing');
        $names = array_keys($itemArgs);
        sort($names);
        $expected = array_merge($covered, ['id']);
        sort($expected);
        requireConsumer($names === $expected, 'comment ' . $method . ' item argument coverage mismatch');
    }
    foreach (['GET' => ['context', 'id', 'password'], 'DELETE' => ['force', 'id', 'password']] as $method => $expected) {
        $itemArgs = null;
        foreach ($item['endpoints'] ?? [] as $endpoint) {
            if (is_array($endpoint) && in_array($method, $endpoint['methods'] ?? [], true)) {
                $itemArgs = $endpoint['args'] ?? null;
                break;
            }
        }
        requireConsumer(is_array($itemArgs), 'comment ' . $method . ' item arguments missing');
        $names = array_keys($itemArgs);
        sort($names);
        sort($expected);
        requireConsumer($names === $expected, 'comment ' . $method . ' item argument coverage mismatch');
    }
    foreach ($cases as $argument => $value) {
        $content = $argument === 'content' ? $value : 'JOOWP-18 arg ' . $argument;
        $post = $postId;
        $parent = $argument === 'parent' ? $parentId : null;
        $author = $me['id'];
        $status = $argument === 'status' ? 'hold' : 'approve';
        $additional = in_array($argument, ['content', 'post', 'parent', 'author', 'status'], true)
            ? [] : [$argument => $value];
        try {
            $created = $admin->comments()->create(new CommentWrite(
                content: $content,
                post: $post,
                parent: $parent,
                author: $author,
                status: $status,
                additional: $additional,
            ));
        } catch (WordPressSdkException $error) {
            throw new RuntimeException('consumer: comment POST ' . $argument . ' failed: ' . $error->errorCode(), 0, $error);
        }
        try {
            $raw = independentContentRead(
                $siteUrl, 'joowp13_admin', $adminPassword, 'comments', $created->id, ['context' => 'edit'],
            );
            requireConsumer(($raw['id'] ?? null) === $created->id, 'comment POST ' . $argument . ' identity mismatch');
            requireConsumer(($raw['post'] ?? null) === $postId, 'comment POST ' . $argument . ' post mismatch');
            if ($argument === 'content') {
                requireConsumer(($raw['content']['raw'] ?? null) === $value['raw'], 'comment POST content lost formatting');
            } elseif ($argument === 'status') {
                requireConsumer(($raw['status'] ?? null) === 'hold', 'comment POST status mismatch');
            } elseif ($argument === 'parent') {
                requireConsumer(($raw['parent'] ?? null) === $parentId, 'comment POST parent mismatch');
            } elseif ($argument === 'meta') {
                requireConsumer(
                    ! array_key_exists('meta', $raw) || is_array($raw['meta']),
                    'comment POST meta shape mismatch',
                );
            } elseif ($argument !== 'post') {
                requireConsumer(($raw[$argument] ?? null) === $value, 'comment POST ' . $argument . ' mismatch');
            }
        } finally {
            $admin->comments()->delete($created->id, force: true);
        }
    }
}
