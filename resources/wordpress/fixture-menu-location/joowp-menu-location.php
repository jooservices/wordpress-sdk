<?php

/**
 * Plugin Name: JOO WordPress SDK disposable menu location
 * Description: Registers local menu locations for installed consumer testing.
 */

declare(strict_types=1);

add_action('after_setup_theme', static function (): void {
    register_nav_menu('joowp_sdk_primary', 'JOO WordPress SDK fixture primary menu');
    register_nav_menu('footer.links', 'JOO WordPress SDK dotted menu location');
});
