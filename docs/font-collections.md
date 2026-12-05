# Font collections

`SiteClient::fontCollections()` reads WordPress Font Library collections from
`wp/v2/font-collections`. A collection is registered by WordPress or site code;
the SDK only reads its REST representation. These methods never install a
font, change a theme, or connect directly to the WordPress database.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient(
    new SiteConfig('https://example.com'),
    credentials: new ApplicationPassword($username, $applicationPassword),
);
$page = $site->fontCollections()->list(1, ['context' => 'view', 'per_page' => 10]);
$collection = $site->fontCollections()->get('google-fonts');
```

`list($page, $filters)` returns `Page<FontCollectionRecord>` with WordPress
totals and navigation. WordPress OPTIONS advertises `context`, `page`, and
`per_page` for the list. The page number is the first argument and must be
positive; do not also pass `page` in filters. `get($slug, $query)` returns a
single record and accepts the advertised `context` argument. Slugs registered
through the WordPress API use lowercase letters, digits, underscores and
hyphens. A missing collection yields `wordpresssdk.resource.missing`.

The record exposes `slug`, `name`, `description`, `categories`,
`fontFamilies`, and complete `data`, including future provider fields.
Fields other than `slug` are nullable because global REST `_fields`
projections can omit them. The SDK checks that collection arrays contain
objects and rejects malformed responses with `wordpresssdk.response.invalid`.
WordPress requires `edit_theme_options` for both routes; anonymous and
lower-privilege requests receive 401 and 403 respectively. [WordPress's
controller](https://developer.wordpress.org/reference/classes/wp_rest_font_collections_controller/)
defines the REST contract, while
[`wp_register_font_collection()`](https://developer.wordpress.org/reference/functions/wp_register_font_collection/)
defines how a site registers a collection.

The audited versions are WordPress 7.1.5, 7.0.9 and 6.9.12. The installed
Composer consumer runs on each version against a disposable MU plugin that
registers one local system-font collection. It checks live OPTIONS methods,
args and schema, paginated list, detail, independent direct REST data, Unicode
description, permission errors, not-found behavior, and Docker cleanup. It
does not download fonts or depend on Google Fonts being reachable.
