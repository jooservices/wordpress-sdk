<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/IndependentVerifier.php';

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;

$envPath = getenv('WP_TEST_ENV_FILE');
if ($envPath === false || ! is_file($envPath)) {
    throw new RuntimeException('WP_TEST_ENV_FILE must point to the disposable test environment.');
}

$env = parse_ini_file($envPath);
if (! is_array($env)) {
    throw new RuntimeException('Could not load disposable test environment.');
}

$port = $env['WP_TEST_PORT'] ?? null;
$user = $env['WP_TEST_ADMIN_USER'] ?? null;
$password = $env['WP_TEST_APP_PASSWORD'] ?? null;
if (! is_string($port) || ! is_string($user) || ! is_string($password)) {
    throw new RuntimeException('Disposable test environment is incomplete.');
}

$siteUrl = 'http://127.0.0.1:' . $port;
$sdk = SiteClient::withApplicationPassword(new SiteConfig($siteUrl, true), $user, $password);
$marker = 'sdk-consumer-' . bin2hex(random_bytes(5));
$content = '<!-- wp:heading {"level":2} --><h2>Xin chào SDK</h2><!-- /wp:heading -->';
$postId = null;
$typedIds = [];
$bookId = null;
$customPluginActive = false;
$mediaIds = [];

try {
    $created = $sdk->request('POST', 'wp/v2/posts', body: [
        'title' => $marker,
        'content' => $content,
        'status' => 'draft',
    ]);
    if (! is_array($created->data)) {
        throw new RuntimeException('SDK returned a malformed created post.');
    }
    $postId = $created->data['id'] ?? null;
    if (! is_int($postId) || $created->status !== 201) {
        throw new RuntimeException('SDK did not create a draft post.');
    }

    $read = $sdk->request('GET', 'wp/v2/posts/' . $postId, ['context' => 'edit']);
    if (! is_array($read->data) || ($read->data['id'] ?? null) !== $postId) {
        throw new RuntimeException('SDK did not read its created post.');
    }

    $page = $sdk->paginator('wp/v2/posts', [
        'search' => $marker,
        'status' => 'draft',
        'context' => 'edit',
        'per_page' => 1,
    ])->page();
    $listed = $page->items[0] ?? null;
    if (! is_array($listed) || ($listed['id'] ?? null) !== $postId) {
        throw new RuntimeException('SDK paginator did not find its draft post.');
    }
    $field = $listed['content'] ?? null;
    if (! is_array($field)) {
        throw new RuntimeException('SDK paginator returned malformed post content.');
    }
    $formatted = RawRenderedField::fromWordPress($field);
    if (! is_string($formatted->raw) || ! str_contains($formatted->raw, '<!-- wp:heading')) {
        throw new RuntimeException('SDK paginator lost raw Gutenberg formatting.');
    }

    $raw = IndependentVerifier::readPost($siteUrl, $user, $password, $postId);
    $contentField = $raw['content'] ?? null;
    $persisted = is_array($contentField) ? ($contentField['raw'] ?? null) : null;
    if (! is_string($persisted) || ! str_contains($persisted, '<!-- wp:heading')) {
        throw new RuntimeException('Independent REST read did not find the stored Gutenberg block.');
    }
    if (! str_contains($persisted, 'Xin chào SDK')) {
        throw new RuntimeException('Independent REST read lost Unicode content.');
    }
    $rendered = $contentField['rendered'] ?? null;
    if (! is_string($rendered) || ! str_contains($rendered, '<h2') || ! str_contains($rendered, 'Xin chào SDK')) {
        throw new RuntimeException('WordPress did not render the stored heading.');
    }

    foreach (['posts' => 'post', 'pages' => 'page'] as $resource => $type) {
        $typed = $sdk->{$resource}()->create(new ContentWrite(
            title: $marker . '-' . $type,
            content: $content,
            status: 'draft',
        ));
        $typedIds[$resource] = $typed->id;
        if ($typed->type !== $type || $typed->status !== 'draft') {
            throw new RuntimeException('Typed client returned an invalid draft.');
        }
        if ($sdk->{$resource}()->get($typed->id, 'edit')->content?->raw !== $content) {
            throw new RuntimeException('Typed client lost raw block formatting.');
        }
        $embedded = $sdk->{$resource}()->get($typed->id, 'embed');
        if ($embedded->id !== $typed->id || $embedded->content !== null || $embedded->title?->rendered === null) {
            throw new RuntimeException('Typed item embed context did not respect WordPress fields.');
        }
        $published = $sdk->{$resource}()->update($typed->id, new ContentWrite(status: 'publish'));
        if ($published->status !== 'publish' || ! is_string($published->link)) {
            throw new RuntimeException('Typed client did not publish content.');
        }
        $listed = $sdk->{$resource}()->page(['include' => [$typed->id], 'status' => 'publish'])->items;
        if (count($listed) !== 1 || $listed[0]->id !== $typed->id) {
            throw new RuntimeException('Typed client did not list published content.');
        }
        $oneShot = $sdk->{$resource}()->list([
            'include' => [$typed->id], 'offset' => 0, '_fields' => 'title',
        ]);
        if (count($oneShot->items) !== 1 || $oneShot->items[0]->id !== $typed->id) {
            throw new RuntimeException('Typed one-shot list lost the projected content ID.');
        }
        $projected = $sdk->{$resource}()->get($typed->id, fields: ['title'], excerptLength: 3);
        if ($projected->id !== $typed->id || $projected->title?->rendered !== $marker . '-' . $type) {
            throw new RuntimeException('Typed item read lost the projected title.');
        }
        $independent = IndependentVerifier::readResource($siteUrl, $user, $password, $resource, $typed->id);
        $field = $independent['content'] ?? null;
        if (! is_array($field) || ($field['raw'] ?? null) !== $content) {
            throw new RuntimeException('Independent REST read did not preserve typed content formatting.');
        }
        $public = IndependentVerifier::readPublicHtml($siteUrl, $published->link);
        if (! str_contains($public, '<h2') || ! str_contains($public, 'Xin chào SDK')) {
            throw new RuntimeException('Published content is absent from the public WordPress view.');
        }
        $template = 'sdk-fixture-template.php';
        $replaced = $sdk->{$resource}()->replace($typed->id, new ContentWrite(
            additional: ['template' => $template],
        ));
        $templateRead = IndependentVerifier::readResource($siteUrl, $user, $password, $resource, $typed->id);
        $templateHtml = IndependentVerifier::readPublicHtml($siteUrl, $published->link);
        if (
            $replaced->id !== $typed->id || ($templateRead['template'] ?? null) !== $template
            || ! str_contains($templateHtml, 'data-sdk-template="fixture"')
            || ! str_contains($templateHtml, 'Xin chào SDK')
        ) {
            throw new RuntimeException('Typed replace did not select and render the registered template.');
        }
        $patched = $sdk->{$resource}()->patch($typed->id, new ContentWrite(
            additional: ['template' => ''],
        ));
        $defaultRead = IndependentVerifier::readResource($siteUrl, $user, $password, $resource, $typed->id);
        $defaultHtml = IndependentVerifier::readPublicHtml($siteUrl, $published->link);
        if (
            $patched->id !== $typed->id || ($defaultRead['template'] ?? null) !== ''
            || str_contains($defaultHtml, 'data-sdk-template="fixture"')
            || ! str_contains($defaultHtml, 'Xin chào SDK')
        ) {
            throw new RuntimeException('Typed patch did not restore the default template and content.');
        }
        $objectContent = '<!-- wp:paragraph --><p>Raw object via consumer</p><!-- /wp:paragraph -->';
        $sdk->{$resource}()->update($typed->id, new ContentWrite(content: ['raw' => $objectContent]));
        $objectRead = IndependentVerifier::readResource($siteUrl, $user, $password, $resource, $typed->id);
        $objectField = $objectRead['content'] ?? null;
        if (! is_array($objectField) || ($objectField['raw'] ?? null) !== $objectContent) {
            throw new RuntimeException('Independent REST read lost a raw object write.');
        }
        $trashed = $sdk->{$resource}()->delete($typed->id);
        $trashedRead = IndependentVerifier::readResource($siteUrl, $user, $password, $resource, $typed->id);
        if (
            $trashed->permanent || $trashed->record->status !== 'trash'
            || ($trashedRead['status'] ?? null) !== 'trash'
        ) {
            throw new RuntimeException('Typed client did not move content to Trash.');
        }
        if (! $sdk->{$resource}()->delete($typed->id, force: true)->permanent) {
            throw new RuntimeException('Typed client did not permanently delete its content.');
        }
        if (IndependentVerifier::resourceStatus($siteUrl, $user, $password, $resource, $typed->id) !== 404) {
            throw new RuntimeException('Independent REST read still finds permanently deleted content.');
        }
        unset($typedIds[$resource]);
    }

    $pluginRoute = 'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type';
    $sdk->request('POST', $pluginRoute, body: ['status' => 'active']);
    $customPluginActive = true;
    $books = $sdk->postType('sdk_book');
    $book = $books->create(new ContentWrite(title: $marker . '-book', content: $content, status: 'publish'));
    $bookId = $book->id;
    if ($book->type !== 'sdk_book' || $books->get($bookId, 'edit')->content?->raw !== $content) {
        throw new RuntimeException('Consumer custom post type failed to preserve block content.');
    }
    $bookRaw = IndependentVerifier::readContentRoute($siteUrl, $user, $password, 'sdk/v1/library-items', $bookId);
    $bookContent = $bookRaw['content'] ?? null;
    if (! is_array($bookContent) || ($bookContent['raw'] ?? null) !== $content) {
        throw new RuntimeException('Independent verifier lost custom type block content.');
    }
    $books->update($bookId, new ContentWrite(content: 'Second book version'));
    $revisions = $books->revisions($bookId)->list(['context' => 'edit']);
    $revision = $revisions->items[0] ?? null;
    if (
        $revision === null || $revision->parent !== $bookId
        || $books->revisions($bookId)->get($revision->id, 'edit')->id !== $revision->id
    ) {
        throw new RuntimeException('Consumer could not inspect custom type revisions.');
    }
    $revisionRaw = IndependentVerifier::readContentRoute(
        $siteUrl,
        $user,
        $password,
        'sdk/v1/library-items/' . $bookId . '/revisions',
        $revision->id,
    );
    if (($revisionRaw['parent'] ?? null) !== $bookId) {
        throw new RuntimeException('Independent verifier could not inspect the revision.');
    }
    $autosave = $books->autosaves($bookId)->create(new ContentWrite(content: 'Consumer autosave'));
    if ($autosave->parent !== $bookId || $books->autosaves($bookId)->get($autosave->id, 'edit')->id !== $autosave->id) {
        throw new RuntimeException('Consumer could not create and inspect custom type autosaves.');
    }
    $autosaveRaw = IndependentVerifier::readContentRoute(
        $siteUrl,
        $user,
        $password,
        'sdk/v1/library-items/' . $bookId . '/autosaves',
        $autosave->id,
    );
    $autosaveContent = $autosaveRaw['content'] ?? null;
    if (! is_array($autosaveContent) || ($autosaveContent['raw'] ?? null) !== 'Consumer autosave') {
        throw new RuntimeException('Independent verifier lost the custom type autosave.');
    }
    $publishedRaw = IndependentVerifier::readContentRoute($siteUrl, $user, $password, 'sdk/v1/library-items', $bookId);
    $publishedContent = $publishedRaw['content'] ?? null;
    if (! is_array($publishedContent) || ($publishedContent['raw'] ?? null) !== 'Second book version') {
        throw new RuntimeException('Autosave unexpectedly changed published custom type content.');
    }
    $deletedRevision = $books->revisions($bookId)->delete($revision->id);
    if (
        ! $deletedRevision->deleted || $deletedRevision->previous->id !== $revision->id
        || IndependentVerifier::contentRouteStatus(
            $siteUrl,
            $user,
            $password,
            'sdk/v1/library-items/' . $bookId . '/revisions',
            $revision->id,
        ) !== 404
    ) {
        throw new RuntimeException('Consumer could not verify custom type revision deletion.');
    }

    $image = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC',
        true,
    );
    foreach ([false, true] as $multipart) {
        $attachment = $sdk->media()->uploads()->uploadBytes(
            $image,
            $marker . ($multipart ? '-multipart' : '-binary') . '.png',
            'image/png',
            new MediaWrite(altText: 'Consumer image', post: $postId),
            multipart: $multipart,
        );
        $mediaIds[] = $attachment->id;
        if ($attachment->mimeType !== 'image/png' || ! is_string($attachment->sourceUrl)) {
            throw new RuntimeException('Installed SDK did not return typed media metadata.');
        }
        $independentMedia = IndependentVerifier::readResource(
            $siteUrl,
            $user,
            $password,
            'media',
            $attachment->id,
        );
        if (
            ($independentMedia['alt_text'] ?? null) !== 'Consumer image'
            || ($independentMedia['post'] ?? null) !== $postId
            || IndependentVerifier::readPublicHtml($siteUrl, $attachment->sourceUrl) !== $image
        ) {
            throw new RuntimeException('Independent media metadata or asset differs from SDK upload.');
        }
        $sdk->media()->update($attachment->id, new MediaWrite(altText: 'Updated consumer image'));
        $updatedMedia = IndependentVerifier::readResource(
            $siteUrl,
            $user,
            $password,
            'media',
            $attachment->id,
        );
        if (($updatedMedia['alt_text'] ?? null) !== 'Updated consumer image') {
            throw new RuntimeException('Independent media read lost the updated alt text.');
        }
        if ($sdk->media()->postProcess($attachment->id)->id !== $attachment->id) {
            throw new RuntimeException('Installed SDK did not post-process the image.');
        }
        $edited = $sdk->media()->edit($attachment->id, ['src' => $attachment->sourceUrl, 'rotation' => 90]);
        $mediaIds[] = $edited->id;
        if (! is_string($edited->sourceUrl) || $edited->id === $attachment->id) {
            throw new RuntimeException('Installed SDK did not edit the image.');
        }
        if (IndependentVerifier::readPublicHtml($siteUrl, $edited->sourceUrl) === $image) {
            throw new RuntimeException('Independent asset read did not find the edited image.');
        }
        foreach ([$edited->id, $attachment->id] as $id) {
            $sdk->media()->delete($id);
            if (IndependentVerifier::resourceStatus($siteUrl, $user, $password, 'media', $id) !== 404) {
                throw new RuntimeException('Independent REST still finds deleted media.');
            }
            $mediaIds = array_values(array_diff($mediaIds, [$id]));
        }
    }

    echo "Consumer package install, typed CRUD, history, media, independent REST and public view: OK\n";
} finally {
    foreach (array_reverse($mediaIds) as $id) {
        $sdk->media()->delete($id);
    }
    if (is_int($bookId)) {
        $sdk->postType('sdk_book')->delete($bookId, force: true);
    }
    if ($customPluginActive) {
        $sdk->request(
            'POST',
            'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type',
            body: ['status' => 'inactive'],
        );
    }
    foreach ($typedIds as $resource => $id) {
        $sdk->{$resource}()->delete($id, force: true);
    }
    if (is_int($postId)) {
        $sdk->request('DELETE', 'wp/v2/posts/' . $postId, ['force' => true]);
    }
}
