# WordPress site settings

`$site->settings()->get()` reads the settings exposed by the stock `GET /wp/v2/settings` REST endpoint. WordPress requires the site's `manage_options` capability; the SDK uses the existing authentication and error contracts. This client does not read the WordPress database.

```php
$settings = $site->settings()->get();
echo $settings->title . PHP_EOL;
echo $settings->postsPerPage . PHP_EOL;
```

`SiteSettings` types all 20 fields present in the WordPress 7.1.5, 7.0.9 and 6.9.12 REST schema: `title`, `description`, `url`, `email`, `timezone`, `date_format`, `time_format`, `start_of_week`, `language`, `use_smilies`, `default_category`, `default_post_format`, `posts_per_page`, `show_on_front`, `page_on_front`, `page_for_posts`, `default_ping_status`, `default_comment_status`, `site_logo` and `site_icon`. PHP properties use camel case for multiword names. A field omitted by a site's schema is `null`. WordPress can also return `null` for a registered setting when its stored value does not validate against the schema; the SDK preserves that value. Other wrong types raise `wordpresssdk.response.invalid`. Settings registered by plugins remain in `additional` without an invented SDK schema.

The GET operation advertises no query arguments on all three supported WordPress versions. The installed Composer consumer checks live OPTIONS, reads every core field and a temporary plugin setting, compares values to an independent REST GET and verifies anonymous/subscriber denial.

## Changing settings

`update()`, `replace()` and `patch()` call the advertised `POST`, `PUT` and `PATCH` aliases respectively. Each accepts a `SettingsWrite` and returns a fresh `SiteSettings`. The write DTO exposes named PHP properties for all 20 core writable fields and `additional` for plugin-registered fields. A `null` named argument means "leave unchanged"; to explicitly send JSON null for a core setting, put its REST field name with null in `additional`. Empty changes and duplicate or wrong-type core fields in `additional` are rejected before HTTP. WordPress validates values, capabilities and extension schemas. Do not blindly send every field returned by GET back in a write: WordPress returns null for a stored value that fails its schema, but rejects writing that null with `rest_invalid_stored_value` (HTTP 500) to avoid deleting the option.

```php
use JOOservices\WordPressSdk\Dto\SettingsWrite;

$updated = $site->settings()->patch(new SettingsWrite(
    title: 'New site title',
    postsPerPage: 12,
    additional: ['my_plugin_setting' => 'enabled'],
));
```

WordPress handles PUT and PATCH as partial updates to registered settings, so `replace()` does not erase fields omitted from `SettingsWrite`. On the 7.1.5 disposable site, PATCHing `use_smilies` from true to false returns false in the write response, while a separate GET returns null. The SDK preserves both responses as WordPress sends them; callers should not assume that a returned boolean write value will survive a separate read. The installed Composer consumer checks all 20 writable fields against live OPTIONS and posts every nonnull current field, then tests PUT and PATCH changes, plugin fields, independent REST readback, validation failures, lower-role and anonymous denials, an invalid stored-value null rejection, and restoration of the original settings in `finally` on all three supported WordPress versions. The tests run only against disposable localhost WordPress sites.
