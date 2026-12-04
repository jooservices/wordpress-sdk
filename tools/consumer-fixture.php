<?php

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "consumer: usage requires an autoload path and a loopback URL\n");
    exit(2);
}

foreach (array_keys(getenv()) as $name) {
    if (str_starts_with($name, 'WP_FIXTURE_') && str_contains($name, 'PASSWORD')) {
        fwrite(STDERR, "consumer: fixture secret was passed into the package consumer\n");
        exit(1);
    }
}

$autoload = $argv[1];
$url = $argv[2];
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

$client = new JOOservices\WordPressSdk\SiteClient($url);
if ($client->siteUrl !== $url) {
    fwrite(STDERR, "consumer: SiteClient did not keep the fixture URL\n");
    exit(1);
}

echo "consumer: installed jooservices/wordpress-sdk and constructed SiteClient\n";
