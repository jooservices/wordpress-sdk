<?php

declare(strict_types=1);

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php tools/export-rest-inventory.php <site-url> <wordpress-version> <output-json>\n");
    exit(2);
}

[, $url, $version, $output] = $argv;
$host = parse_url($url, PHP_URL_HOST);
if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "Inventory export is restricted to a disposable loopback WordPress fixture.\n");
    exit(2);
}

$config = new SiteConfig($url, allowHttp: true);
$index = SiteClient::withDiscovery($config, ClientBuilder::create()->withRedirects(false)->build())
    ->discovery()->index();
$namespaces = $index->namespaces;
sort($namespaces, SORT_STRING);
$routes = $index->routes;
ksort($routes, SORT_STRING);
$operations = 0;
foreach ($routes as &$methods) {
    sort($methods, SORT_STRING);
    $operations += count($methods);
}
unset($methods);

$inventory = [
    'wordpress_version' => $version,
    'fixture' => 'stock WordPress, no plugins',
    'namespaces' => $namespaces,
    'route_count' => count($routes),
    'operation_count' => $operations,
    'routes' => $routes,
];
$json = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (file_put_contents($output, $json . "\n") === false) {
    fwrite(STDERR, "Cannot write inventory.\n");
    exit(1);
}

fwrite(STDOUT, sprintf("Exported %d routes and %d route/method operations.\n", count($routes), $operations));
