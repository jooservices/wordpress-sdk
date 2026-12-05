<?php

/**
 * Plugin Name: JOOWP block discovery fixture
 * Description: Registers a formatted local pattern and pins external directory responses for disposable tests.
 */

declare(strict_types=1);

add_action('init', static function (): void {
    register_block_pattern_category('joowp-sdk-featured', [
        'label' => 'JOOWP Featured',
        'description' => 'Disposable SDK pattern category',
    ]);
    register_block_pattern('joowp-sdk/hero', [
        'title' => 'JOOWP Hero',
        'description' => 'Disposable SDK pattern',
        'content' => '<!-- wp:paragraph --><p><strong>JOOWP formatted pattern</strong></p><!-- /wp:paragraph -->',
        'categories' => ['joowp-sdk-featured'],
        'keywords' => ['joowp', 'hero'],
        'blockTypes' => ['core/paragraph'],
        'postTypes' => ['post'],
        'templateTypes' => ['single'],
        'viewportWidth' => 640,
        'inserter' => true,
    ]);
});

add_filter('pre_http_request', static function ($preempt, $args, $url) {
    if (! is_string($url) || ! str_starts_with($url, 'https://api.wordpress.org/patterns/1.0/')) {
        return $preempt;
    }
    $patterns = [[
        'id' => 271828,
        'title' => ['rendered' => 'JOOWP Directory Hero'],
        'pattern_content' => '<!-- wp:paragraph --><p><em>JOOWP remote pattern</em></p><!-- /wp:paragraph -->',
        'category_slugs' => ['featured'],
        'meta' => [
            'wpop_keywords' => 'joowp,hero',
            'wpop_description' => 'Pinned pattern directory fixture',
            'wpop_viewport_width' => 800,
            'wpop_block_types' => ['core/paragraph'],
        ],
    ]];
    return [
        'headers' => [],
        'body' => wp_json_encode($patterns),
        'response' => ['code' => 200, 'message' => 'OK'],
        'cookies' => [],
    ];
}, 10, 3);

add_filter('plugins_api', static function ($result, $action, $args) {
    if ($action !== 'query_plugins' || ! is_object($args)) {
        return $result;
    }
    $term = $args->block ?? null;
    if (! is_string($term) || ! str_starts_with($term, 'joowp-sdk-')) {
        return $result;
    }
    if ($term === 'joowp-sdk-error') {
        return new WP_Error('plugins_api_failed', 'Pinned directory failure.');
    }
    if ($term !== 'joowp-sdk-card') {
        return (object) ['plugins' => []];
    }
    return (object) ['plugins' => [[
        'blocks' => [['name' => 'joowp-sdk/card', 'title' => 'JOOWP Card']],
        'name' => 'JOOWP Card Blocks',
        'short_description' => 'Disposable block directory fixture',
        'slug' => 'joowp-sdk-card',
        'rating' => 90,
        'num_ratings' => 8,
        'active_installs' => 100,
        'author_block_rating' => 80,
        'author_block_count' => 2,
        'author' => 'JOOWP Fixture',
        'icons' => ['1x' => 'block-default'],
        'last_updated' => '2026-01-01 00:00:00',
    ]]];
}, 10, 3);
