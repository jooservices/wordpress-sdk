<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Discovery\AccessStatus;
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
try {
    $created = $admin->request('POST', 'wp/v2/posts', [], [
        'status' => 'draft', 'title' => 'JOOWP-13 SDK consumer smoke', 'content' => $content,
    ]);
    requireConsumer($created->status === 201, 'authenticated write failed');
    $data = json_decode($created->body, true, 512, JSON_THROW_ON_ERROR);
    $postId = is_array($data) ? ($data['id'] ?? null) : null;
    requireConsumer(is_int($postId), 'created post ID missing');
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
    expectAuthCode($subscriber, 'wordpresssdk.auth.forbidden');
    expectAuthCode(new SiteClient($config), 'wordpresssdk.auth.unauthorized');
    expectAuthCode(
        new SiteClient($config, credentials: new ApplicationPassword('joowp13_admin', 'invalid-test-password')),
        'wordpresssdk.auth.unauthorized',
    );
} finally {
    if (is_int($secondPostId)) {
        $admin->request('DELETE', 'wp/v2/posts/' . $secondPostId, ['force' => true]);
    }
    if (is_int($postId)) {
        $admin->request('DELETE', 'wp/v2/posts/' . $postId, ['force' => true]);
    }
}
echo "consumer: SDK discovery/auth/response/pagination/errors/write/format/cleanup passed via installed Composer package\n";
