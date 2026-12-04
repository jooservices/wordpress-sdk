<?php

declare(strict_types=1);

$state = getenv('JOOWP_HTTP_STATE');
if ($state === false) {
    http_response_code(500);
    exit;
}
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(is_string($requestUri) ? $requestUri : '/', PHP_URL_PATH);
$path = is_string($path) ? preg_replace('~^/wp-json~', '', $path) : null;
if ($path === '/auth') {
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($authorization !== 'Basic ' . base64_encode('test-user:test-password')) {
        http_response_code(401);
        echo '{"code":"rest_not_logged_in"}';
        return;
    }
    header('Content-Type: application/json');
    echo '{"id":1}';
    return;
}
if ($path === '/forbidden') {
    http_response_code(403);
    echo '{"code":"rest_forbidden"}';
    return;
}
if ($path === '/cross-redirect') {
    header('Location: https://other.invalid/capture', true, 302);
    return;
}
if ($path === '/slow') {
    usleep(2_000_000);
    header('Content-Type: application/json');
    echo '{}';
    return;
}
if ($path === '/redirect') {
    header('Location: /target', true, 302);
    return;
}
if ($path === '/target') {
    file_put_contents($state . '/target', 'visited');
    echo '{}';
    return;
}
if ($path === '/retry' || $path === '/retry-post') {
    $key = ltrim($path, '/');
    $file = $state . '/' . $key;
    $count = (int) @file_get_contents($file) + 1;
    file_put_contents($file, (string) $count);
    http_response_code($count === 1 ? 503 : 200);
    header('Content-Type: application/json');
    echo '{}';
    return;
}
http_response_code(404);
echo '{}';
