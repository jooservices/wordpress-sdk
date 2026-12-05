# WordPress site settings

`$site->settings()->get()` reads the settings exposed by the stock `GET /wp/v2/settings` REST endpoint. WordPress requires the site's `manage_options` capability; the SDK uses the existing authentication and error contracts. This client does not read the WordPress database.

```php
$settings = $site->settings()->get();
echo $settings->title . PHP_EOL;
echo $settings->postsPerPage . PHP_EOL;
```

`SiteSettings` types all 20 fields present in the WordPress 7.1.5, 7.0.9 and 6.9.12 REST schema: `title`, `description`, `url`, `email`, `timezone`, `date_format`, `time_format`, `start_of_week`, `language`, `use_smilies`, `default_category`, `default_post_format`, `posts_per_page`, `show_on_front`, `page_on_front`, `page_for_posts`, `default_ping_status`, `default_comment_status`, `site_logo` and `site_icon`. PHP properties use camel case for multiword names. A field omitted by a site's schema is `null`. WordPress can also return `null` for a registered setting when its stored value does not validate against the schema; the SDK preserves that value. Other wrong types raise `wordpresssdk.response.invalid`. Settings registered by plugins remain in `additional` without an invented SDK schema.

The GET operation advertises no query arguments on all three supported WordPress versions. The installed Composer consumer checks live OPTIONS, reads every core field and a temporary plugin setting, compares values to an independent REST GET and verifies anonymous/subscriber denial. Settings writes belong to JOOWP-153.
