<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Discovery\AccessStatus;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

if ($argc !== 4) {
    fwrite(STDERR, "consumer: expected autoload, loopback URL and a private credentials file\n");
    exit(2);
}
foreach (array_keys(getenv()) as $name) {
    if (str_starts_with($name, 'WP_FIXTURE_') && str_contains($name, 'PASSWORD')) {
        fwrite(STDERR, "consumer: fixture secret was passed in the environment\n");
        exit(1);
    }
}
[$script, $autoload, $url, $credentialsPath] = $argv;
$parts = parse_url($url);
$scheme = is_array($parts) ? (string) ($parts['scheme'] ?? '') : '';
$host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
$port = is_array($parts) ? (int) ($parts['port'] ?? 0) : 0;
$path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';
$hasExtra = is_array($parts) && (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']));
if ($scheme !== 'http' || $host !== '127.0.0.1' || $path !== '' || $hasExtra || $port < 1024 || $port > 65535) {
    fwrite(STDERR, "consumer: refusing non-loopback site URL\n");
    exit(1);
}
require $autoload;
require __DIR__ . '/media-create-fixture.php';
require __DIR__ . '/media-update-fixture.php';
require __DIR__ . '/media-list-fixture.php';
require __DIR__ . '/media-edit-fixture.php';
require __DIR__ . '/comments-fixture.php';
require __DIR__ . '/comments-arguments-fixture.php';
require __DIR__ . '/categories-fixture.php';
require __DIR__ . '/pattern-categories-fixture.php';
require __DIR__ . '/tags-fixture.php';
require __DIR__ . '/menus-fixture.php';
require __DIR__ . '/menu-items-fixture.php';
require __DIR__ . '/menu-locations-fixture.php';
require __DIR__ . '/definitions-fixture.php';
require __DIR__ . '/search-fixture.php';
require __DIR__ . '/settings-read-fixture.php';
require __DIR__ . '/settings-write-fixture.php';
require __DIR__ . '/plugins-read-fixture.php';
require __DIR__ . '/plugins-install-fixture.php';
require __DIR__ . '/plugins-delete-fixture.php';
require __DIR__ . '/plugins-status-fixture.php';
require __DIR__ . '/themes-read-fixture.php';
require __DIR__ . '/theme-styles-fixture.php';
require __DIR__ . '/template-reads-fixture.php';
require __DIR__ . '/template-lookups-fixture.php';
require __DIR__ . '/template-writes-fixture.php';
require __DIR__ . '/url-details-fixture.php';
require __DIR__ . '/block-types-fixture.php';
require __DIR__ . '/widget-types-fixture.php';
require __DIR__ . '/widgets-fixture.php';
require __DIR__ . '/sidebars-fixture.php';
require __DIR__ . '/block-discovery-fixture.php';
require __DIR__ . '/block-renderer-fixture.php';
require __DIR__ . '/oembed-fixture.php';
require __DIR__ . '/oembed-proxy-fixture.php';
require __DIR__ . '/rest-indexes-fixture.php';
require __DIR__ . '/abilities-fixture.php';
require __DIR__ . '/font-collections-fixture.php';
require __DIR__ . '/font-families-fixture.php';
require __DIR__ . '/font-faces-fixture.php';
require __DIR__ . '/icons-fixture.php';
require __DIR__ . '/site-health-fixture.php';
require __DIR__ . '/navigations-fixture.php';
require __DIR__ . '/posts-pages-contract-fixture.php';
require __DIR__ . '/posts-pages-history-fixture.php';
require __DIR__ . '/synced-blocks-fixture.php';
require __DIR__ . '/synced-block-history-fixture.php';
require __DIR__ . '/custom-taxonomies-fixture.php';
require __DIR__ . '/users-read-fixture.php';
require __DIR__ . '/users-write-fixture.php';
require __DIR__ . '/application-passwords-read-fixture.php';
require __DIR__ . '/application-passwords-create-fixture.php';
require __DIR__ . '/application-passwords-update-fixture.php';
require __DIR__ . '/application-passwords-delete-fixture.php';
$installedPath = dirname($autoload) . '/composer/installed.json';
$payload = json_decode((string) file_get_contents($installedPath), true, 512, JSON_THROW_ON_ERROR);
$packages = is_array($payload) && array_is_list($payload) ? $payload : (is_array($payload) ? ($payload['packages'] ?? []) : []);
$names = [];
foreach ($packages as $package) {
    if (is_array($package) && isset($package['name']) && is_string($package['name'])) {
        $names[] = $package['name'];
    }
}
if (!in_array('jooservices/wordpress-sdk', $names, true)) {
    fwrite(STDERR, "consumer: installed package set is missing jooservices/wordpress-sdk\n");
    exit(1);
}
if (!is_file($credentialsPath)) {
    fwrite(STDERR, "consumer: private credentials file is missing\n");
    exit(1);
}
$credentials = json_decode((string) file_get_contents($credentialsPath), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($credentials) || !is_string($credentials['admin'] ?? null) || !is_string($credentials['subscriber'] ?? null)) {
    fwrite(STDERR, "consumer: private credentials file is invalid\n");
    exit(1);
}
function requireConsumer(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('consumer: ' . $message);
    }
}
function expectAuthCode(SiteClient $client, string $code): void
{
    try {
        $client->request('POST', 'wp/v2/posts', [], ['status' => 'draft', 'title' => 'Must not create']);
        throw new RuntimeException('consumer: unauthorised write succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === $code, 'unexpected auth failure code');
    }
}
/** @return array<array-key, mixed> */
function independentContentRead(
    string $siteUrl,
    string $user,
    string $password,
    string $resource,
    int | string | null $id = null,
    array $query = [],
    int $expectedStatus = 200,
): array {
    if (in_array($resource, ['posts', 'pages', 'blocks', 'navigation', 'media', 'comments', 'categories', 'tags', 'menus', 'menu-items', 'menu-locations', 'search', 'settings', 'widgets', 'sidebars'], true)) {
        $route = 'wp/v2/' . $resource;
    } elseif (preg_match('~^sdk/v1/(?:library-items(?:/[1-9][0-9]*/(?:revisions|autosaves))?|genres|labels)$~D', $resource) === 1) {
        $route = $resource;
    } elseif (preg_match('~^(?:blocks|posts|pages)/[1-9][0-9]*/(?:revisions|autosaves)$~D', $resource) === 1) {
        $route = 'wp/v2/' . $resource;
    } else {
        throw new RuntimeException('consumer: invalid independent resource');
    }
    $route = '/wp-json/' . $route . ($id !== null ? '/' . $id : '');
    $url = $siteUrl . $route;
    if ($query !== []) {
        $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $handle = curl_init($url);
    requireConsumer($handle !== false, 'independent REST client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $user . ':' . $password,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === $expectedStatus, 'independent REST read failed');
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($data), 'independent REST response is malformed');

    return $data;
}
function independentPublicHtml(string $siteUrl, string $link): string
{
    $site = parse_url($siteUrl);
    $target = parse_url($link);
    requireConsumer(
        is_array($site) && is_array($target)
        && ($site['scheme'] ?? null) === ($target['scheme'] ?? null)
        && ($site['host'] ?? null) === ($target['host'] ?? null)
        && ($site['port'] ?? null) === ($target['port'] ?? null),
        'public URL is outside the disposable WordPress origin',
    );
    $handle = curl_init($link);
    requireConsumer($handle !== false, 'independent public client missing');
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    requireConsumer(is_string($body) && $status === 200, 'independent public view failed');

    return $body;
}
$config = new SiteConfig($url, allowHttp: true);
$admin = new SiteClient($config, credentials: new ApplicationPassword('joowp13_admin', $credentials['admin']));
$subscriber = new SiteClient($config, credentials: new ApplicationPassword('joowp13_subscriber', $credentials['subscriber']));
$me = json_decode($admin->request('GET', 'wp/v2/users/me')->body, true, 512, JSON_THROW_ON_ERROR);
requireConsumer(is_array($me) && ($me['slug'] ?? null) === 'joowp13_admin', 'authenticated read failed');
$adminDiscovery = $admin->discovery();
$subscriberDiscovery = $subscriber->discovery();
$adminIndex = $adminDiscovery->index();
$subscriberIndex = $subscriberDiscovery->index();
requireConsumer($adminIndex->hasNamespace('wp/v2'), 'core namespace was not discovered');
requireConsumer($adminIndex->hasRoute('wp/v2/posts'), 'posts route was not discovered');
requireConsumer(!$adminIndex->hasRoute('joowp-missing/v1/items'), 'missing route was reported present');
requireConsumer(in_array('POST', $adminIndex->advertisedMethods('wp/v2/posts'), true), 'advertised POST missing');
requireConsumer($subscriberIndex->advertisedMethods('wp/v2/posts') === $adminIndex->advertisedMethods('wp/v2/posts'), 'WordPress index did not advertise the same methods');
$options = $adminDiscovery->options('wp/v2/posts');
requireConsumer(in_array('GET', $options->methods, true) && in_array('POST', $options->methods, true), 'OPTIONS methods missing');
requireConsumer($options->schema !== [], 'OPTIONS schema missing');
requireConsumer($adminDiscovery->capabilities()->allows('edit_posts') === true, 'administrator capability missing');
requireConsumer($subscriberDiscovery->capabilities()->allows('edit_posts') === false, 'subscriber capability unexpectedly present');
requireConsumer($adminDiscovery->probeRead('wp/v2/users/me') === AccessStatus::Allowed, 'administrator read probe failed');
requireConsumer((new SiteClient($config))->discovery()->probeRead('wp/v2/users/me') === AccessStatus::Denied, 'anonymous read probe did not deny');
$content = '<!-- wp:paragraph --><p>JOOWP-13 Tiếng Việt <strong>formatted</strong></p><!-- /wp:paragraph -->';
$postId = null;
$secondPostId = null;
$typedIds = [];
$bookId = null;
$noteId = null;
$stockId = null;
$customPluginActive = false;
$mediaIds = [];
try {
    verifyRestIndexes(new SiteClient($config), $url);
    verifyAbilities($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyFontCollections($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyFontFamilies($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyFontFaces($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyPatternCategories($admin, $subscriber, $url, $credentials['admin']);
    verifyIcons($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifySiteHealth($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyNavigations($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyPostsPagesContracts($url, $credentials['admin']);
    verifySettingsRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyPluginsRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyThemesRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyThemeStyles($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyTemplateReads($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyTemplateLookups($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyTemplateWrites($admin, $subscriber, $url, $credentials['admin']);
    verifyTemplatePartWrites($admin, $subscriber, $url, $credentials['admin']);
    verifyUrlDetails($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyBlockTypesRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyWidgetTypes($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyWidgets($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifySidebars($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyBlockDiscoveryRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyOEmbed($admin, new SiteClient($config), $url);
    verifyOEmbedProxy($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    $created = $admin->request('POST', 'wp/v2/posts', [], [
        'status' => 'draft', 'title' => 'JOOWP-13 SDK consumer smoke', 'content' => $content,
    ]);
    requireConsumer($created->status === 201, 'authenticated write failed');
    $data = json_decode($created->body, true, 512, JSON_THROW_ON_ERROR);
    $postId = is_array($data) ? ($data['id'] ?? null) : null;
    requireConsumer(is_int($postId), 'created post ID missing');
    verifyBlockRenderer($admin, $subscriber, new SiteClient($config), $url, $credentials['admin'], $postId);
    verifySyncedBlocks($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifySyncedBlockHistory($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    $read = $admin->read('wp/v2/posts/' . $postId, ['context' => 'edit']);
    requireConsumer(is_array($read->data) && is_array($read->data['content'] ?? null), 'read DTO is missing content');
    $field = RawRenderedField::fromWordPress($read->data['content']);
    requireConsumer($field->raw === $content, 'formatted post did not round-trip');
    requireConsumer(is_string($field->rendered) && str_contains($field->rendered, '<strong>formatted</strong>'), 'rendered formatting missing');
    $second = $admin->request('POST', 'wp/v2/posts', [], [
        'status' => 'draft', 'title' => 'JOOWP-12 second pagination fixture', 'content' => 'Second',
    ]);
    $secondData = json_decode($second->body, true, 512, JSON_THROW_ON_ERROR);
    $secondPostId = is_array($secondData) ? ($secondData['id'] ?? null) : null;
    requireConsumer(is_int($secondPostId), 'second draft ID missing');
    $pages = iterator_to_array($admin->paginate('wp/v2/posts', [
        'status' => 'draft', 'context' => 'edit', 'per_page' => 1,
    ])->pages());
    requireConsumer(count($pages) === 2, 'draft pagination did not stop after two pages');
    $pageIds = [];
    foreach ($pages as $page) {
        requireConsumer(count($page->items) === 1 && is_int($page->items[0]['id'] ?? null), 'invalid page item');
        $pageIds[] = $page->items[0]['id'];
    }
    sort($pageIds);
    $expectedIds = [$postId, $secondPostId];
    sort($expectedIds);
    requireConsumer($pageIds === $expectedIds, 'pagination lost filtered draft IDs');
    foreach ([
        ['wp/v2/posts/999999999', 'wordpresssdk.resource.missing'],
        ['joowp-missing/v1/items', 'wordpresssdk.route.unavailable'],
    ] as [$route, $code]) {
        try {
            $admin->read($route);
            throw new RuntimeException('consumer: missing resource succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'unexpected absent-resource category');
        }
    }
    try {
        $admin->request('POST', 'wp/v2/posts', [], ['status' => 'invalid-sdk-status']);
        throw new RuntimeException('consumer: invalid status succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'invalid status category');
    }
    foreach (['posts' => 'post', 'pages' => 'page'] as $resource => $type) {
        $client = $admin->{$resource}();
        $created = $client->create(new ContentWrite(
            title: 'JOOWP-15 ' . $type . ' ' . bin2hex(random_bytes(4)),
            content: $content,
            status: 'draft',
        ));
        $typedIds[$resource] = $created->id;
        requireConsumer($created->type === $type && $created->status === 'draft', 'typed draft create failed');
        $edit = $client->get($created->id, 'edit');
        requireConsumer($edit->content?->raw === $content, 'typed edit read lost raw Gutenberg markup');
        $view = $client->get($created->id, 'view');
        requireConsumer($view->content?->raw === null && is_string($view->content?->rendered), 'typed view context failed');
        $embed = $client->get($created->id, 'embed');
        requireConsumer($embed->id === $created->id && $embed->content === null, 'typed embed context failed');
        $independent = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $resource, $created->id, ['context' => 'edit']);
        requireConsumer(($independent['content']['raw'] ?? null) === $content, 'independent REST lost raw Gutenberg markup');
        $draftPage = $client->page(['include' => [$created->id], 'status' => 'draft', 'context' => 'edit']);
        requireConsumer(count($draftPage->items) === 1 && $draftPage->items[0]->id === $created->id, 'typed draft page failed');
        $published = $client->update($created->id, new ContentWrite(status: 'publish'));
        requireConsumer($published->status === 'publish' && is_string($published->link), 'typed publish failed');
        $listed = $client->list(['include' => [$created->id], 'offset' => 0, '_fields' => 'title']);
        requireConsumer(count($listed->items) === 1 && $listed->items[0]->id === $created->id, 'typed projected list failed');
        $independentList = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $resource, query: ['include' => [$created->id]]);
        requireConsumer(($independentList[0]['id'] ?? null) === $created->id, 'independent REST list failed');
        $public = independentPublicHtml($url, $published->link);
        requireConsumer(str_contains($public, '<strong>formatted</strong>'), 'public view lost formatting');
        $replaced = $client->replace($created->id, new ContentWrite(title: 'JOOWP-15 replaced'));
        requireConsumer($replaced->title?->raw === 'JOOWP-15 replaced', 'typed PUT failed');
        $patchContent = '<!-- wp:paragraph --><p>JOOWP-15 changed <em>Gutenberg</em></p><!-- /wp:paragraph -->';
        $patched = $client->patch($created->id, new ContentWrite(content: ['raw' => $patchContent]));
        requireConsumer($patched->content?->raw === $patchContent, 'typed PATCH lost changed raw markup');
        $patchedRaw = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $resource, $created->id, ['context' => 'edit']);
        $patchedField = $patchedRaw['content'] ?? null;
        requireConsumer(
            is_array($patchedField) && ($patchedField['raw'] ?? null) === $patchContent,
            'independent REST lost changed PATCH content',
        );
        verifyPostsPagesHistory($admin, $url, $credentials['admin'], $resource, $created->id, $patchContent);
        $trashed = $client->delete($created->id);
        requireConsumer(! $trashed->permanent && $trashed->record->status === 'trash', 'typed Trash failed');
        $trashRaw = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $resource, $created->id, ['context' => 'edit']);
        requireConsumer(($trashRaw['status'] ?? null) === 'trash', 'independent REST did not find Trash state');
        $deleted = $client->delete($created->id, force: true);
        requireConsumer($deleted->permanent && $deleted->record->id === $created->id, 'typed permanent delete failed');
        $missing = independentContentRead(
            $url, 'joowp13_admin', $credentials['admin'], $resource, $created->id,
            expectedStatus: 404,
        );
        requireConsumer(is_string($missing['code'] ?? null), 'permanent delete still appears in independent REST');
        unset($typedIds[$resource]);
    }
    $pluginRoute = 'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type';
    $admin->request('POST', $pluginRoute, body: ['status' => 'active']);
    $customPluginActive = true;
    verifySettingsRead($admin, $subscriber, new SiteClient($config), $url, $credentials['admin'], true);
    verifySettingsWrite($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
    verifyDefinitionResources($admin, $subscriber, $url, $credentials['admin']);
    verifyCustomTaxonomyTerms($admin, $subscriber, $url, $credentials['admin']);
    $type = $admin->discovery()->postType('sdk_book');
    requireConsumer(
        $type->namespace === 'sdk/v1' && $type->base === 'library-items'
        && $type->route === 'sdk/v1/library-items',
        'custom post type route discovery failed',
    );
    $books = $admin->postType('sdk_book');
    $book = $books->create(new ContentWrite(title: 'JOOWP-16 book', content: $content, status: 'publish'));
    $bookId = $book->id;
    requireConsumer($book->type === 'sdk_book', 'typed custom post type create failed');
    requireConsumer($books->get($bookId, 'edit')->content?->raw === $content, 'custom post type raw read failed');
    $bookRaw = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $type->route, $bookId, ['context' => 'edit']);
    $bookContent = $bookRaw['content'] ?? null;
    requireConsumer(is_array($bookContent) && ($bookContent['raw'] ?? null) === $content, 'independent custom type read failed');
    $books->update($bookId, new ContentWrite(content: 'JOOWP-16 published version two'));
    $history = $books->revisions($bookId)->list(['context' => 'edit']);
    $revision = $history->items[0] ?? null;
    requireConsumer($revision !== null && $revision->parent === $bookId, 'custom revision list failed');
    requireConsumer($books->revisions($bookId)->get($revision->id, 'edit')->id === $revision->id, 'custom revision get failed');
    $revisionRaw = independentContentRead(
        $url, 'joowp13_admin', $credentials['admin'],
        $type->route . '/' . $bookId . '/revisions', $revision->id,
        ['context' => 'edit'],
    );
    requireConsumer(($revisionRaw['parent'] ?? null) === $bookId, 'independent revision state failed');
    $autosave = $books->autosaves($bookId)->create(new ContentWrite(content: 'JOOWP-16 autosaved draft'));
    requireConsumer($autosave->parent === $bookId, 'custom autosave create failed');
    requireConsumer($books->autosaves($bookId)->get($autosave->id, 'edit')->id === $autosave->id, 'custom autosave get failed');
    $wrongAutosaveId = $autosave->id + 1000000;
    $wrongRaw = independentContentRead(
        $url, 'joowp13_admin', $credentials['admin'],
        $type->route . '/' . $bookId . '/autosaves', $wrongAutosaveId,
        ['context' => 'edit'],
    );
    requireConsumer(($wrongRaw['id'] ?? null) === $autosave->id,
        'WordPress custom autosave ID behavior changed');
    try {
        $books->autosaves($bookId)->get($wrongAutosaveId, 'edit');
        throw new RuntimeException('consumer: mismatched custom autosave ID was returned');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing',
            'custom autosave ID mismatch category');
    }
    $autosaveRaw = independentContentRead(
        $url, 'joowp13_admin', $credentials['admin'],
        $type->route . '/' . $bookId . '/autosaves', $autosave->id,
        ['context' => 'edit'],
    );
    $autosavedContent = $autosaveRaw['content'] ?? null;
    requireConsumer(
        is_array($autosavedContent) && ($autosavedContent['raw'] ?? null) === 'JOOWP-16 autosaved draft',
        'independent autosave state failed',
    );
    $bookAfterAutosave = independentContentRead($url, 'joowp13_admin', $credentials['admin'], $type->route, $bookId, ['context' => 'edit']);
    $publishedContent = $bookAfterAutosave['content'] ?? null;
    requireConsumer(
        is_array($publishedContent) && ($publishedContent['raw'] ?? null) === 'JOOWP-16 published version two',
        'autosave changed published content',
    );
    $revisionDelete = $books->revisions($bookId)->delete($revision->id);
    requireConsumer($revisionDelete->deleted && $revisionDelete->previous->id === $revision->id, 'custom revision delete failed');
    independentContentRead(
        $url, 'joowp13_admin', $credentials['admin'],
        $type->route . '/' . $bookId . '/revisions', $revision->id,
        expectedStatus: 404,
    );
    $notes = $admin->postType('sdk_note');
    $note = $notes->create(new ContentWrite(title: 'JOOWP-16 no history', status: 'draft'));
    $noteId = $note->id;
    foreach ([$notes->revisions($noteId), $notes->autosaves($noteId)] as $missingHistory) {
        try {
            $missingHistory->list();
            throw new RuntimeException('consumer: absent custom history route succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.route.unavailable', 'absent history category: ' . $error->errorCode());
        }
    }
    $stock = $admin->posts()->create(new ContentWrite(title: 'JOOWP-16 stock revision', status: 'publish'));
    $stockId = $stock->id;
    $admin->posts()->update($stockId, new ContentWrite(content: 'Revision check'));
    verifySearchResources($admin, $subscriber, new SiteClient($config), $url, $credentials['admin'], $stockId);
    $stockRevision = $admin->posts()->revisions($stockId)->list()->items[0] ?? null;
    requireConsumer($stockRevision !== null, 'stock revision missing');
    try {
        $admin->posts()->revisions($stockId)->delete($stockRevision->id);
        throw new RuntimeException('consumer: stock revision delete unexpectedly succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'stock revision permission category');
    }
    $mediaOptions = json_decode($admin->request('OPTIONS', 'wp/v2/media')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($mediaOptions) && is_array($mediaOptions['endpoints'] ?? null), 'media OPTIONS invalid');
    $urlUploadAdvertised = false;
    foreach ($mediaOptions['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('POST', $endpoint['methods'] ?? [], true)
            && is_array($endpoint['args'] ?? null) && array_key_exists('url', $endpoint['args'])) {
            $urlUploadAdvertised = true;
        }
    }
    $media = $admin->media();
    $image = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC',
        true,
    );
    requireConsumer(is_string($image), 'media fixture image invalid');
    foreach ([false, true] as $multipart) {
        $uploaded = $media->uploads()->uploadBytes(
            $image,
            'joowp17-' . bin2hex(random_bytes(4)) . '.png',
            'image/png',
            new MediaWrite(
                altText: 'JOOWP-17 image', post: $postId,
                title: ['raw' => 'JOOWP-17 media title'],
                caption: ['raw' => 'JOOWP-17 media caption'],
            ),
            multipart: $multipart,
        );
        $mediaIds[] = $uploaded->id;
        requireConsumer(
            $uploaded->mimeType === 'image/png' && $uploaded->altText === 'JOOWP-17 image'
            && $uploaded->post === $postId && is_string($uploaded->sourceUrl),
            'typed media upload metadata failed',
        );
        requireConsumer(independentPublicHtml($url, $uploaded->sourceUrl) === $image, 'public media bytes mismatch');
        $stored = independentContentRead($url, 'joowp13_admin', $credentials['admin'], 'media', $uploaded->id, ['context' => 'edit']);
        requireConsumer(
            ($stored['alt_text'] ?? null) === 'JOOWP-17 image' && ($stored['post'] ?? null) === $postId
            && ($stored['caption']['raw'] ?? null) === 'JOOWP-17 media caption',
            'independent media metadata mismatch',
        );
        requireConsumer($media->get($uploaded->id, 'edit')->id === $uploaded->id, 'media GET failed');
        requireConsumer($media->list(['include' => [$uploaded->id]])->items[0]->id === $uploaded->id, 'media list failed');
        requireConsumer($media->page(['include' => [$uploaded->id]])->items[0]->id === $uploaded->id, 'media page failed');
        foreach (['update', 'replace', 'patch'] as $method) {
            $alt = 'JOOWP-17 ' . $method;
            requireConsumer($media->{$method}($uploaded->id, new MediaWrite(altText: $alt))->altText === $alt, 'media update failed');
            $readBack = independentContentRead($url, 'joowp13_admin', $credentials['admin'], 'media', $uploaded->id);
            requireConsumer(($readBack['alt_text'] ?? null) === $alt, 'media update not persisted');
        }
        foreach (['0', ''] as $title) {
            $media->update($uploaded->id, new MediaWrite(title: ['raw' => $title]));
            $titleRead = independentContentRead(
                $url, 'joowp13_admin', $credentials['admin'], 'media', $uploaded->id, ['context' => 'edit'],
            );
            requireConsumer(($titleRead['title']['raw'] ?? null) === $title, 'raw media title did not persist');
        }
        if ($urlUploadAdvertised && ! $multipart) {
            $path = parse_url($uploaded->sourceUrl, PHP_URL_PATH);
            requireConsumer(is_string($path) && str_starts_with($path, '/wp-content/uploads/'), 'media source path invalid');
            $sideloaded = $media->uploads()->createFromUrl(
                'http://wordpress' . $path,
                new MediaWrite(altText: 'JOOWP-17 URL sideload'),
            );
            $mediaIds[] = $sideloaded->id;
            requireConsumer(
                $sideloaded->altText === 'JOOWP-17 URL sideload' && is_string($sideloaded->sourceUrl),
                'URL sideload response metadata invalid',
            );
            $sideloadedBytes = independentPublicHtml($url, $sideloaded->sourceUrl);
            $imageSize = getimagesizefromstring($sideloadedBytes);
            requireConsumer(
                is_array($imageSize) && $imageSize[0] === 10 && $imageSize[1] === 20,
                'URL sideload public image dimensions mismatch',
            );
            $sideloadedRaw = independentContentRead(
                $url, 'joowp13_admin', $credentials['admin'], 'media', $sideloaded->id,
            );
            requireConsumer(
                ($sideloadedRaw['alt_text'] ?? null) === 'JOOWP-17 URL sideload'
                && ($sideloadedRaw['mime_type'] ?? null) === 'image/png',
                'URL sideload independent metadata mismatch',
            );
            $media->delete($sideloaded->id);
            $mediaIds = array_values(array_diff($mediaIds, [$sideloaded->id]));
        }
        requireConsumer($media->postProcess($uploaded->id)->id === $uploaded->id, 'media post-process failed');
        $edited = $media->edit($uploaded->id, ['src' => $uploaded->sourceUrl, 'rotation' => 90]);
        $mediaIds[] = $edited->id;
        requireConsumer($edited->id !== $uploaded->id && is_string($edited->sourceUrl), 'media edit failed');
        requireConsumer(independentPublicHtml($url, $edited->sourceUrl) !== $image, 'media edit did not change public bytes');
        foreach ([$edited->id, $uploaded->id] as $id) {
            requireConsumer($media->delete($id)->record->id === $id, 'media delete failed');
            independentContentRead($url, 'joowp13_admin', $credentials['admin'], 'media', $id, expectedStatus: 404);
            $mediaIds = array_values(array_diff($mediaIds, [$id]));
        }
    }
    verifyMediaCreateArguments($admin, $url, $credentials['admin'], $image, $postId, $urlUploadAdvertised, $mediaIds);
    verifyMediaUpdateArguments($admin, $url, $credentials['admin'], $image, $postId, $mediaIds);
    verifyMediaCollectionFilters($admin, $url, $credentials['admin'], $image, $postId, $mediaIds);
    verifyMediaEditArguments($admin, $url, $credentials['admin'], $image, $postId, $mediaIds);
    verifyCommentResources($admin, $subscriber, $url, $credentials['admin'], $stockId);
    verifyCategoryResources($admin, $subscriber, $url, $credentials['admin'], $stockId);
    verifyTagResources($admin, $subscriber, $url, $credentials['admin'], $stockId);
    verifyMenuResources($admin, $subscriber, $url, $credentials['admin'], $stockId);
    verifyMenuItemResources($admin, $subscriber, $url, $credentials['admin']);
    verifyMenuLocationResources($admin, $subscriber, $url, $credentials['admin']);
    verifyUsersRead($admin, $subscriber, $url, $credentials['admin'], $credentials['subscriber']);
    verifyApplicationPasswordReads($admin, $subscriber, $url, $credentials['admin'], $credentials['subscriber']);
    verifyApplicationPasswordCreate($admin, $subscriber, $url, $credentials['admin'], $credentials['subscriber']);
    verifyApplicationPasswordUpdates($admin, $subscriber, $url, $credentials['admin']);
    verifyApplicationPasswordRevocation($admin, $subscriber, $url, $credentials['admin']);
    try {
        $media->uploads()->uploadBytes('large', 'joowp17-large.txt', 'text/plain', maxBytes: 2);
        throw new RuntimeException('consumer: oversized upload succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.upload.toolarge', 'upload size error category');
    }
    try {
        $subscriber->media()->uploads()->uploadBytes('text', 'joowp17-private.txt', 'text/plain');
        throw new RuntimeException('consumer: subscriber media upload succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'media permission error category');
    }
    try {
        $media->uploads()->uploadBytes('MZbad', 'joowp17-blocked.exe', 'application/x-msdownload');
        throw new RuntimeException('consumer: unsupported media upload succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.upload.rejected', 'media type error category');
    }
    foreach (['posts', 'pages'] as $resource) {
        try {
            $subscriber->{$resource}()->create(new ContentWrite(title: 'Must not create', status: 'draft'));
            throw new RuntimeException('consumer: typed subscriber write succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'typed permission error category');
        }
        try {
            $admin->{$resource}()->create(new ContentWrite(status: 'invalid-sdk-status'));
            throw new RuntimeException('consumer: typed invalid status succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'typed validation error category');
        }
    }
    expectAuthCode($subscriber, 'wordpresssdk.auth.forbidden');
    expectAuthCode(new SiteClient($config), 'wordpresssdk.auth.unauthorized');
    expectAuthCode(
        new SiteClient($config, credentials: new ApplicationPassword('joowp13_admin', 'invalid-test-password')),
        'wordpresssdk.auth.unauthorized',
    );
    verifyUsersWrite($admin, $subscriber, $url, $credentials['admin']);
} finally {
    foreach (array_reverse($mediaIds) as $id) {
        $admin->media()->delete($id);
    }
    if (is_int($stockId)) {
        $admin->posts()->delete($stockId, force: true);
    }
    if (is_int($noteId)) {
        $admin->postType('sdk_note')->delete($noteId, force: true);
    }
    if (is_int($bookId)) {
        $admin->postType('sdk_book')->delete($bookId, force: true);
    }
    if ($customPluginActive) {
        $admin->request('POST', 'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type', body: ['status' => 'inactive']);
    }
    foreach ($typedIds as $resource => $id) {
        $admin->{$resource}()->delete($id, force: true);
    }
    if (is_int($secondPostId)) {
        $admin->request('DELETE', 'wp/v2/posts/' . $secondPostId, ['force' => true]);
    }
    if (is_int($postId)) {
        $admin->request('DELETE', 'wp/v2/posts/' . $postId, ['force' => true]);
    }
}
verifyPluginStatus($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
verifyPluginInstall($admin, $subscriber, new SiteClient($config), $url, $credentials['admin']);
echo "consumer: SDK discovery/auth/response/pagination/errors/typed posts/pages/custom history/media/comments/categories/tags/pattern-categories/menus/menu-items/menu-locations/definitions/custom-taxonomies/plugins-read/plugin-install/plugin-status/plugin-delete/themes-read/theme-styles/template-reads/template-lookups/template-writes/template-part-writes/url-details/block-types/widget-types/widgets/sidebars/icons/font-families/font-faces/block-discovery/block-renderer/oembed/site-health/synced-blocks/synced-block-history/users-read/users-write/app-password-reads/app-password-create/app-password-updates/app-password-revocation/format/cleanup passed via installed Composer package\n";
