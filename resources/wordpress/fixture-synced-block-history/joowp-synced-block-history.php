<?php

/**
 * Plugin Name: JOOWP synced block history test fixture
 * Description: Allows an editor to delete revisions of their own synced blocks in disposable tests.
 */

declare(strict_types=1);

add_filter('map_meta_cap', static function (array $caps, string $cap, int $userId, array $args): array {
    if ($cap !== 'delete_post' || ! isset($args[0])) {
        return $caps;
    }

    $revision = get_post((int) $args[0]);
    if ($revision === null || $revision->post_type !== 'revision') {
        return $caps;
    }

    $parent = get_post($revision->post_parent);
    if ($parent === null || $parent->post_type !== 'wp_block') {
        return $caps;
    }

    return user_can($userId, 'delete_post', $parent->ID) ? ['exist'] : $caps;
}, 10, 4);
