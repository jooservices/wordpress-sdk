<?php

/**
 * Plugin Name: JOOWP dynamic block renderer fixture
 * Description: Registers a deterministic dynamic block with nested attributes for disposable SDK tests.
 */

declare(strict_types=1);

add_action('init', static function (): void {
    register_block_type('joowp-sdk/echo', [
        'api_version' => 3,
        'attributes' => [
            'message' => ['type' => 'string', 'default' => ''],
            'options' => [
                'type' => 'object',
                'default' => [],
                'properties' => [
                    'tone' => ['type' => 'string'],
                    'meta' => [
                        'type' => 'object',
                        'properties' => ['level' => ['type' => 'integer']],
                    ],
                ],
            ],
        ],
        'render_callback' => static function (array $attributes): string {
            $message = $attributes['message'] ?? '';
            $tone = $attributes['options']['tone'] ?? 'plain';
            $level = $attributes['options']['meta']['level'] ?? 0;
            return '<div class="joowp-render" data-tone="' . esc_attr((string) $tone)
                . '" data-level="' . esc_attr((string) $level) . '"><strong>'
                . esc_html((string) $message) . '</strong></div>';
        },
    ]);
});
