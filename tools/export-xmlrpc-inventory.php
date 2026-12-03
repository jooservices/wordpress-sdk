<?php

declare(strict_types=1);

use JOOservices\Client\Client\ClientBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php tools/export-xmlrpc-inventory.php <site-url> <wordpress-version> <output-json>\n");
    exit(2);
}

[, $url, $version, $output] = $argv;
$parts = parse_url($url);
if ($parts === false || ! in_array($parts['host'] ?? null, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
    fwrite(STDERR, "Inventory export is restricted to a disposable loopback WordPress fixture.\n");
    exit(2);
}

$factory = new Psr17Factory();
$request = $factory->createRequest('POST', rtrim($url, '/') . '/xmlrpc.php')
    ->withHeader('Content-Type', 'text/xml')
    ->withBody($factory->createStream('<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params/></methodCall>'));
$response = ClientBuilder::create()->withRedirects(false)->build()->sendRequest($request);
if ($response->getStatusCode() !== 200) {
    fwrite(STDERR, "XML-RPC discovery returned HTTP " . $response->getStatusCode() . ".\n");
    exit(1);
}

$document = new DOMDocument();
$previousErrors = libxml_use_internal_errors(true);
$loaded = $document->loadXML((string) $response->getBody(), LIBXML_NONET);
libxml_clear_errors();
libxml_use_internal_errors($previousErrors);
if (! $loaded) {
    fwrite(STDERR, "XML-RPC discovery returned malformed XML.\n");
    exit(1);
}

$nodes = (new DOMXPath($document))->query('/methodResponse/params/param/value/array/data/value/string');
if ($nodes === false || $nodes->length === 0) {
    fwrite(STDERR, "XML-RPC discovery returned no method list.\n");
    exit(1);
}

$methods = [];
foreach ($nodes as $node) {
    $method = trim($node->textContent);
    if ($method === '' || ! preg_match('/^[A-Za-z][A-Za-z0-9.]+$/', $method)) {
        fwrite(STDERR, "XML-RPC discovery returned an invalid method name.\n");
        exit(1);
    }
    $methods[] = $method;
}
$methods = array_values(array_unique($methods));
sort($methods, SORT_STRING);

$inventory = [
    'wordpress_version' => $version,
    'fixture' => 'stock WordPress, no plugins',
    'method_count' => count($methods),
    'methods' => $methods,
];
$json = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (file_put_contents($output, $json . "\n") === false) {
    fwrite(STDERR, "Cannot write XML-RPC inventory.\n");
    exit(1);
}

fwrite(STDOUT, sprintf("Exported %d XML-RPC methods.\n", count($methods)));
