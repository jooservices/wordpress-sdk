<?php

/** Disposable system-font collection fixture. Never install on a real site. */

add_action('init', static function (): void {
    wp_register_font_collection('joowp-system-fonts', [
        'name' => 'JOO System Fonts',
        'description' => 'Bộ font hệ thống thử nghiệm.',
        'font_families' => [
            [
                'font_family_settings' => [
                    'name' => 'System UI',
                    'slug' => 'joowp-system-ui',
                    'fontFamily' => 'system-ui, sans-serif',
                ],
                'categories' => ['sans-serif'],
            ],
        ],
        'categories' => [
            ['name' => 'Sans Serif', 'slug' => 'sans-serif'],
        ],
    ]);
});
