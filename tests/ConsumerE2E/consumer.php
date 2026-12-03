<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/IndependentVerifier.php';

use JOOservices\WordPressSdk\Configuration\SiteConfig;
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

try {
    $created = $sdk->request('POST', 'wp/v2/posts', body: [
        'title' => $marker,
        'content' => $content,
        'status' => 'draft',
    ]);
    $postId = $created->data['id'] ?? null;
    if (! is_int($postId) || $created->status !== 201) {
        throw new RuntimeException('SDK did not create a draft post.');
    }

    $read = $sdk->request('GET', 'wp/v2/posts/' . $postId, ['context' => 'edit']);
    if (($read->data['id'] ?? null) !== $postId) {
        throw new RuntimeException('SDK did not read its created post.');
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

    echo "Consumer package install, SDK write/read, independent raw/rendered REST check: OK\n";
} finally {
    if (is_int($postId)) {
        $sdk->request('DELETE', 'wp/v2/posts/' . $postId, ['force' => true]);
    }
}
