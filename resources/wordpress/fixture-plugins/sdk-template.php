<?php

/**
 * Plugin Name: JOOservices SDK template fixture
 * Description: Registers a non-default post and page template on disposable test sites.
 */

declare(strict_types=1);

foreach (['post', 'page'] as $postType) {
    add_filter('theme_' . $postType . '_templates', static function (array $templates): array {
        $templates['sdk-fixture-template.php'] = 'SDK fixture template';

        return $templates;
    });
}

add_filter('template_include', static function (string $template): string {
    if (
        is_singular(['post', 'page'])
        && get_page_template_slug(get_queried_object_id()) === 'sdk-fixture-template.php'
    ) {
        return __DIR__ . '/templates/content.php';
    }

    return $template;
});
