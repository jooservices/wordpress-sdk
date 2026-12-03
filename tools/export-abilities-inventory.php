<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php tools/export-abilities-inventory.php <site-url> <wordpress-version> <output-json>\n");
    exit(2);
}

[, $url, $version, $output] = $argv;
if (! in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
    fwrite(STDERR, "Ability inventory export is restricted to a disposable loopback WordPress fixture.\n");
    exit(2);
}

$username = getenv('WP_TEST_ADMIN_USER');
$password = getenv('WP_TEST_APP_PASSWORD');
if (! is_string($username) || $username === '' || ! is_string($password) || $password === '') {
    fwrite(STDERR, "Missing disposable fixture application-password credentials.\n");
    exit(2);
}

$client = SiteClient::withApplicationPassword(new SiteConfig($url, allowHttp: true), $username, $password);
$abilities = [];
foreach ($client->paginator('wp-abilities/v1/abilities', ['per_page' => 100])->pages() as $page) {
    foreach ($page->items as $item) {
        if (! is_array($item) || ! is_string($item['name'] ?? null)) {
            throw new RuntimeException('Ability listing contains an invalid item.');
        }
        $abilities[] = $item['name'];
    }
}
sort($abilities, SORT_STRING);
$abilities = array_values(array_unique($abilities));
$inventory = [
    'wordpress_version' => $version,
    'fixture' => 'stock WordPress, no plugins; authenticated administrator',
    'ability_count' => count($abilities),
    'abilities' => $abilities,
];
$json = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (file_put_contents($output, $json . "\n") === false) {
    throw new RuntimeException('Cannot write ability inventory.');
}

fwrite(STDOUT, sprintf("Exported %d REST-exposed abilities.\n", count($abilities)));
