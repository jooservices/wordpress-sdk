<?php

declare(strict_types=1);

/**
 * Runs inside the disposable WordPress CLI container with `wp eval-file`.
 * Maps every registered REST route/method, XML-RPC method and built-in Ability
 * to the bundled core source file and line of its callback, proving that the
 * fixture advertises stock WordPress surface only.
 */

global $wp_version;

$rest_operations = [];
foreach (rest_get_server()->get_routes() as $route => $endpoints) {
    foreach ($endpoints as $endpoint) {
        if (! is_array($endpoint) || ! isset($endpoint['methods'], $endpoint['callback'])) {
            continue;
        }

        $callback = $endpoint['callback'];
        if (is_array($callback)) {
            $reflection = new ReflectionMethod($callback[0], $callback[1]);
        } elseif (is_string($callback) && str_contains($callback, '::')) {
            $reflection = new ReflectionMethod($callback);
        } else {
            $reflection = new ReflectionFunction($callback);
        }

        $filename = $reflection->getFileName();
        if (! is_string($filename) || ! str_starts_with($filename, ABSPATH)) {
            throw new RuntimeException(sprintf('Non-core REST callback registered for %s.', $route));
        }
        $source = substr($filename, strlen(ABSPATH)) . ':' . $reflection->getStartLine();

        foreach ($endpoint['methods'] as $method => $enabled) {
            if ($enabled) {
                $rest_operations[$method . ' ' . $route][] = $source;
            }
        }
    }
}

ksort($rest_operations, SORT_STRING);
foreach ($rest_operations as &$sources) {
    $sources = array_values(array_unique($sources));
    sort($sources, SORT_STRING);
}
unset($sources);

require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
$xmlrpc_server = new wp_xmlrpc_server();
$xmlrpc_methods = [];
foreach ($xmlrpc_server->methods as $method => $callback) {
    if (! is_string($callback) || ! str_starts_with($callback, 'this:')) {
        throw new RuntimeException(sprintf('Unexpected XML-RPC callback for %s.', $method));
    }
    $reflection = new ReflectionMethod($xmlrpc_server, substr($callback, 5));
    $filename = $reflection->getFileName();
    if (! is_string($filename) || ! str_starts_with($filename, ABSPATH)) {
        throw new RuntimeException(sprintf('Non-core XML-RPC callback registered for %s.', $method));
    }
    $xmlrpc_methods[$method] = substr($filename, strlen(ABSPATH)) . ':' . $reflection->getStartLine();
}
foreach (['system.getCapabilities' => 'getCapabilities', 'system.listMethods' => 'listMethods',
    'system.multicall' => 'multiCall'] as $method => $callback) {
    $reflection = new ReflectionMethod(IXR_Server::class, $callback);
    $xmlrpc_methods[$method] = substr($reflection->getFileName(), strlen(ABSPATH)) . ':' . $reflection->getStartLine();
}
ksort($xmlrpc_methods, SORT_STRING);

$ability_reflection = new ReflectionFunction('wp_register_core_abilities');
$ability_source = substr($ability_reflection->getFileName(), strlen(ABSPATH))
    . ':' . $ability_reflection->getStartLine();
$core_abilities = [];
foreach (wp_get_abilities() as $name => $ability) {
    if (! str_starts_with($name, 'core/')) {
        throw new RuntimeException(sprintf('Non-core Ability registered: %s.', $name));
    }
    $core_abilities[$name] = $ability_source;
}
ksort($core_abilities, SORT_STRING);

echo json_encode([
    'wordpress_version' => $wp_version,
    'fixture' => 'stock WordPress, no plugins; registered core callbacks',
    'rest' => [
        'operation_count' => count($rest_operations),
        'operations' => $rest_operations,
    ],
    'xmlrpc' => [
        'registered_method_count' => count($xmlrpc_methods),
        'methods' => $xmlrpc_methods,
    ],
    'abilities' => [
        'registered_count' => count($core_abilities),
        'names' => $core_abilities,
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
