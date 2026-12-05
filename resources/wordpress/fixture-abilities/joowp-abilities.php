<?php

/** Disposable Abilities API fixture. Never install this file on a real site. */

add_action('wp_abilities_api_categories_init', static function (): void {
    wp_register_ability_category('sdk-fixture', [
        'label' => 'SDK Fixture',
        'description' => 'Disposable SDK Abilities tests.',
    ]);
});

add_action('wp_abilities_api_init', static function (): void {
    wp_register_ability('joowp/echo', [
        'label' => 'Write fixture value',
        'description' => 'Stores a temporary value for the SDK test.',
        'category' => 'sdk-fixture',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'key' => ['type' => 'string'],
                'text' => ['type' => 'string'],
            ],
            'required' => ['key', 'text'],
            'additionalProperties' => false,
        ],
        'output_schema' => [
            'type' => 'object',
            'properties' => ['echo' => ['type' => 'string']],
            'required' => ['echo'],
        ],
        'execute_callback' => static function (array $input): array {
            set_transient('joowp28-' . $input['key'], $input['text'], MINUTE_IN_SECONDS);
            return ['echo' => $input['text']];
        },
        'permission_callback' => static fn(): bool => current_user_can('edit_posts'),
        'meta' => [
            'show_in_rest' => true,
            'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('joowp/delete', [
        'label' => 'Delete fixture value',
        'description' => 'Deletes a temporary value for the SDK test.',
        'category' => 'sdk-fixture',
        'input_schema' => [
            'type' => 'object',
            'properties' => ['key' => ['type' => 'string']],
            'required' => ['key'],
            'additionalProperties' => false,
        ],
        'output_schema' => [
            'type' => 'object',
            'properties' => ['deleted' => ['type' => 'boolean']],
            'required' => ['deleted'],
        ],
        'execute_callback' => static function (array $input): array {
            return ['deleted' => delete_transient('joowp28-' . $input['key'])];
        },
        'permission_callback' => static fn(): bool => current_user_can('edit_posts'),
        'meta' => [
            'show_in_rest' => true,
            'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('joowp/read-value', [
        'label' => 'Read fixture value',
        'description' => 'Reads the temporary value stored by the SDK test.',
        'category' => 'sdk-fixture',
        'input_schema' => [
            'type' => 'object',
            'properties' => ['key' => ['type' => 'string']],
            'required' => ['key'],
            'additionalProperties' => false,
        ],
        'output_schema' => [
            'type' => 'object',
            'properties' => ['value' => ['type' => 'string']],
            'required' => ['value'],
        ],
        'execute_callback' => static function (array $input): array {
            $value = get_transient('joowp28-' . $input['key']);
            return ['value' => is_string($value) ? $value : ''];
        },
        'permission_callback' => static fn(): bool => current_user_can('edit_posts'),
        'meta' => [
            'show_in_rest' => true,
            'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('joowp/hidden', [
        'label' => 'Hidden fixture value',
        'description' => 'Must not appear in the WordPress REST API.',
        'category' => 'sdk-fixture',
        'output_schema' => ['type' => 'string'],
        'execute_callback' => static fn(): string => 'hidden',
        'permission_callback' => static fn(): bool => true,
        'meta' => ['show_in_rest' => false, 'annotations' => ['readonly' => true]],
    ]);
});
