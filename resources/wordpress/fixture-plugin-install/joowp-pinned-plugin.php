<?php
/**
 * Plugin Name: JOOWP pinned WordPress.org plugin install fixture
 * Description: Routes only the disposable Classic Editor install to a fixed WordPress.org archive.
 */

add_filter('plugins_api', static function ($result, $action, $args) {
    if ($action !== 'plugin_information') {
        return $result;
    }
    if (($args->slug ?? null) === 'joowp-sdk-missing-plugin') {
        return new WP_Error('plugins_api_failed', 'Plugin not found.');
    }
    if (($args->slug ?? null) !== 'classic-editor') {
        return $result;
    }
    return (object) [
        'name' => 'Classic Editor',
        'slug' => 'classic-editor',
        'version' => '1.6.7',
        'download_link' => 'https://downloads.wordpress.org/plugin/classic-editor.1.6.7.zip',
        'language_packs' => [],
    ];
}, 10, 3);

add_filter('upgrader_pre_download', static function ($reply, $package) {
    if ($package !== 'https://downloads.wordpress.org/plugin/classic-editor.1.6.7.zip') {
        return $reply;
    }
    $file = download_url($package);
    if (is_wp_error($file)) {
        return $file;
    }
    if (hash_file('sha256', $file) !== '4b2b45b19c61f627ff8730222692a691023dea3435b35b8db95a2418b45ece65') {
        unlink($file);
        return new WP_Error('joowp_fixture_checksum_failed', 'Pinned WordPress.org plugin checksum mismatch.');
    }
    return $file;
}, 10, 2);
