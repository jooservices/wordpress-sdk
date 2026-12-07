<?php

/**
 * Plugin Name: JOOWP URL details fixture
 * Description: Pins one remote HTML page for the disposable Block Editor URL details consumer.
 */

declare(strict_types=1);

add_filter('pre_http_request', static function ($preempt, $args, $url) {
    if ($url !== 'https://wordpress.org/joowp-sdk-url-details-192') {
        return $preempt;
    }
    return [
        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
        'body' => '<!doctype html><html><head><title>JOO &amp; WP</title>'
            . '<meta name="description" content="Mô tả &amp; tiếp">'
            . '<meta property="og:image" content="https://wordpress.org/joowp-image.png">'
            . '<link rel="icon" href="https://wordpress.org/joowp-icon.ico">'
            . '</head><body>Fixture</body></html>',
        'response' => ['code' => 200, 'message' => 'OK'],
        'cookies' => [],
    ];
}, 10, 3);
