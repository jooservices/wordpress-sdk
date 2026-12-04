<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\CommentWrite;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed-package consumer flow for WordPress comment operations. */
function verifyCommentResources(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
    int $postId,
): void {
    $admin->posts()->update($postId, new ContentWrite(additional: ['comment_status' => 'open']));
    $comments = $admin->comments();
    $publicComments = (new SiteClient(new SiteConfig($siteUrl, allowHttp: true)))->comments();
    $ids = [];
    try {
        $body = 'JOOWP-18 <strong>formatted</strong> comment';
        $parent = $comments->create(new CommentWrite(content: ['raw' => $body], post: $postId, status: 'approve'));
        $ids[] = $parent->id;
        requireConsumer($parent->post === $postId && $parent->content?->raw === $body, 'typed comment creation failed');
        $independent = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword, 'comments', $parent->id, ['context' => 'edit'],
        );
        requireConsumer(
            ($independent['content']['raw'] ?? null) === $body
            && str_contains($independent['content']['rendered'] ?? '', '<strong>formatted</strong>'),
            'independent comment formatting lost',
        );
        requireConsumer(
            str_contains($publicComments->get($parent->id)->content?->rendered ?? '', '<strong>formatted</strong>'),
            'public comment rendering failed',
        );
        try {
            $publicComments->update($parent->id, new CommentWrite(content: 'unauthorized'));
            throw new RuntimeException('consumer: anonymous changed comment');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.unauthorized', 'anonymous comment permission category');
        }
        $reply = $comments->create(new CommentWrite(content: 'JOOWP-18 reply', post: $postId, parent: $parent->id, status: 'approve'));
        $ids[] = $reply->id;
        requireConsumer($reply->parent === $parent->id, 'comment parent not persisted');
        $replyRead = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'comments', $reply->id);
        requireConsumer(($replyRead['parent'] ?? null) === $parent->id, 'independent reply parent mismatch');
        verifyCommentListArguments($admin, $siteUrl, $adminPassword, $postId, $parent->id, $reply->id);
        verifyCommentWriteArguments($admin, $siteUrl, $adminPassword, $postId, $parent->id);
        requireConsumer($comments->get($parent->id, 'edit')->content?->raw === $body, 'typed comment GET failed');
        requireConsumer(
            $comments->get($parent->id, 'edit', 'unused', 'content')->id === $parent->id,
            'comment password/projection GET failed',
        );
        $listed = $comments->list(['post' => [$postId], 'include' => [$parent->id], '_fields' => 'content']);
        requireConsumer(count($listed->items) === 1 && $listed->items[0]->id === $parent->id, 'filtered comment list failed');
        requireConsumer($comments->page(['post' => [$postId], 'per_page' => 1], 1)->items !== [], 'comment page failed');
        foreach (['update', 'replace', 'patch'] as $method) {
            $content = 'JOOWP-18 ' . $method;
            requireConsumer(
                $comments->{$method}($parent->id, new CommentWrite(content: $content))->content?->raw === $content,
                'comment ' . $method . ' failed',
            );
            $raw = independentContentRead(
                $siteUrl, 'joowp13_admin', $adminPassword, 'comments', $parent->id, ['context' => 'edit'],
            );
            requireConsumer(($raw['content']['raw'] ?? null) === $content, 'comment ' . $method . ' not persisted');
        }
        try {
            $subscriber->comments()->update($parent->id, new CommentWrite(content: 'unauthorized'));
            throw new RuntimeException('consumer: subscriber changed comment');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'comment permission category');
        }
        try {
            $comments->get(999999999);
            throw new RuntimeException('consumer: missing comment succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'comment missing category');
        }
        try {
            $comments->create(new CommentWrite(
                content: 'invalid author email',
                post: $postId,
                additional: ['author_email' => 'invalid-email'],
            ));
            throw new RuntimeException('consumer: invalid comment author email succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'comment validation category');
        }
        $trashed = $comments->delete($reply->id);
        requireConsumer(! $trashed->permanent && $trashed->record->status === 'trash', 'comment Trash failed');
        $trashRaw = independentContentRead(
            $siteUrl, 'joowp13_admin', $adminPassword, 'comments', $reply->id, ['context' => 'edit'],
        );
        requireConsumer(($trashRaw['status'] ?? null) === 'trash', 'comment Trash state mismatch');
        $deleted = $comments->delete($reply->id, force: true, password: 'unused');
        requireConsumer($deleted->permanent && $deleted->record->id === $reply->id, 'comment force delete failed');
        $ids = array_values(array_diff($ids, [$reply->id]));
        independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'comments', $reply->id, expectedStatus: 404);
    } finally {
        foreach (array_reverse($ids) as $id) {
            $comments->delete($id, force: true);
        }
    }
}
