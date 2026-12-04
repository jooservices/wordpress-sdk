<?php

/**
 * Plugin Name: JOOservices SDK custom type fixture
 * Description: Optional post types for isolated SDK integration tests.
 */

declare(strict_types=1);

add_action('init', static function (): void {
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
