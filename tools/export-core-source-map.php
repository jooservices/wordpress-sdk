<?php

declare(strict_types=1);

/**
 * Runs inside the disposable WordPress CLI container with `wp eval-file`.
 * The registered callback location is evidence of the bundled core source.
 */

global $wp_version;

$restOperations = [];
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
                $restOperations[$method . ' ' . $route][] = $source;
            }
        }
    }
}

ksort($restOperations, SORT_STRING);
foreach ($restOperations as &$sources) {
    $sources = array_values(array_unique($sources));
    sort($sources, SORT_STRING);
}
unset($sources);

require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
$xmlrpcServer = new wp_xmlrpc_server();
$xmlrpcMethods = [];
foreach ($xmlrpcServer->methods as $method => $callback) {
    if (! is_string($callback) || ! str_starts_with($callback, 'this:')) {
        throw new RuntimeException(sprintf('Unexpected XML-RPC callback for %s.', $method));
    }
    $reflection = new ReflectionMethod($xmlrpcServer, substr($callback, 5));
    $filename = $reflection->getFileName();
    if (! is_string($filename) || ! str_starts_with($filename, ABSPATH)) {
        throw new RuntimeException(sprintf('Non-core XML-RPC callback registered for %s.', $method));
    }
    $xmlrpcMethods[$method] = substr($filename, strlen(ABSPATH)) . ':' . $reflection->getStartLine();
}
foreach (['system.getCapabilities' => 'getCapabilities', 'system.listMethods' => 'listMethods',
    'system.multicall' => 'multiCall'] as $method => $callback) {
    $reflection = new ReflectionMethod(IXR_Server::class, $callback);
    $xmlrpcMethods[$method] = substr($reflection->getFileName(), strlen(ABSPATH)) . ':' . $reflection->getStartLine();
}
ksort($xmlrpcMethods, SORT_STRING);

$abilityReflection = new ReflectionFunction('wp_register_core_abilities');
$abilitySource = substr($abilityReflection->getFileName(), strlen(ABSPATH))
    . ':' . $abilityReflection->getStartLine();
$coreAbilities = [];
foreach (wp_get_abilities() as $name => $ability) {
    if (! str_starts_with($name, 'core/')) {
        throw new RuntimeException(sprintf('Non-core Ability registered: %s.', $name));
    }
    $coreAbilities[$name] = $abilitySource;
}
ksort($coreAbilities, SORT_STRING);

echo json_encode([
    'wordpress_version' => $wp_version,
    'fixture' => 'stock WordPress, no plugins; registered core callbacks',
    'rest' => [
        'operation_count' => count($restOperations),
        'operations' => $restOperations,
    ],
    'xmlrpc' => [
        'registered_method_count' => count($xmlrpcMethods),
        'methods' => $xmlrpcMethods,
    ],
    'abilities' => [
        'registered_count' => count($coreAbilities),
        'names' => $coreAbilities,
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
