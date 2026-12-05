<?php

/**
 * Plugin Name: JOO WordPress SDK disposable sidebar
 * Description: Registers a sidebar for installed Composer consumer testing.
 */

declare(strict_types=1);

add_action('widgets_init', static function (): void {
    register_sidebar([
        'id' => 'joowp_sdk_sidebar',
        'name' => 'JOO WordPress SDK fixture sidebar',
        'description' => 'Disposable sidebar for the SDK consumer fixture.',
        'before_widget' => '<section class="joowp-widget">',
        'after_widget' => '</section>',
        'before_title' => '<h2>',
        'after_title' => '</h2>',
    ]);
    register_sidebar([
        'id' => 'footer.sidebar',
        'name' => 'JOO WordPress SDK dotted sidebar',
    ]);
});
