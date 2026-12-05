<?php

/**
 * Plugin Name: JOOservices SDK custom type fixture
 * Description: Optional post types for isolated SDK integration tests.
 */

declare(strict_types=1);

add_action('rest_api_init', static function (): void {
    register_setting('general', 'joowp_sdk_fixture_setting', [
        'type' => 'string',
        'default' => 'fixture-value',
        'show_in_rest' => true,
    ]);
});

add_action('init', static function (): void {
    register_taxonomy('sdk_genre', ['sdk_book'], [
        'label' => 'SDK Genres',
        'public' => true,
        'hierarchical' => true,
        'show_in_rest' => true,
        'rest_namespace' => 'sdk/v1',
        'rest_base' => 'genres',
    ]);

    register_taxonomy('sdk_label', ['sdk_book'], [
        'label' => 'SDK Labels',
        'public' => true,
        'hierarchical' => false,
        'show_in_rest' => true,
        'rest_namespace' => 'sdk/v1',
        'rest_base' => 'labels',
    ]);

    register_taxonomy('sdk_hidden', ['sdk_book'], [
        'label' => 'SDK Hidden',
        'public' => false,
        'show_in_rest' => false,
    ]);

    register_post_type('sdk_book', [
        'label' => 'SDK Books',
        'public' => true,
        'show_in_rest' => true,
        'rest_namespace' => 'sdk/v1',
        'rest_base' => 'library-items',
        'supports' => ['title', 'editor', 'excerpt', 'author', 'revisions', 'autosave'],
    ]);

    register_post_type('sdk_note', [
        'label' => 'SDK Notes',
        'public' => true,
        'show_in_rest' => true,
        'rest_namespace' => 'sdk/v1',
        'rest_base' => 'notes',
        'supports' => ['title'],
        'revisions_rest_controller_class' => false,
        'autosave_rest_controller_class' => false,
    ]);
});

// Test-only capability policy: prove the REST revision DELETE success path for sdk_book.
add_filter('map_meta_cap', static function (array $caps, string $cap, int $userId, array $args): array {
    if ($cap !== 'delete_post' || ! isset($args[0])) {
        return $caps;
    }

    $revision = get_post((int) $args[0]);
    if ($revision === null || $revision->post_type !== 'revision') {
        return $caps;
    }

    $parent = get_post($revision->post_parent);
    if ($parent === null || $parent->post_type !== 'sdk_book') {
        return $caps;
    }

    return user_can($userId, 'delete_post', $parent->ID) ? ['exist'] : $caps;
}, 10, 4);

// Test-only: allow URL sideload to fetch an asset from this disposable WordPress container.
add_filter('http_request_host_is_external', static function (bool $external, string $host, string $url): bool {
    $path = parse_url($url, PHP_URL_PATH);
    return $host === 'wordpress' && is_string($path) && str_starts_with($path, '/wp-content/uploads/')
        ? true : $external;
}, 10, 3);
