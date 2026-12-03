<?php

declare(strict_types=1);

echo '<!doctype html><html><head>';
wp_head();
echo '</head><body><main data-sdk-template="fixture">';
while (have_posts()) {
    the_post();
    the_title('<h1>', '</h1>');
    the_content();
}
echo '</main>';
wp_footer();
echo '</body></html>';
