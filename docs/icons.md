# Icon REST resources

`$site->icons()` reads WordPress SVG icons. `$site->iconCollections()` reads collection metadata. Both are external PHP clients over the stock WordPress REST API; the SDK preserves the server's SVG string in `IconRecord::content` and the full JSON object in `data`.

```php
$page = $site->icons()->list(1, ['search' => 'heart', 'per_page' => 10]);
$icon = $site->icons()->get('core/heart');
$svg = $icon->content;

// WordPress 7.1 or later:
$collections = $site->iconCollections()->list();
$collection = $site->iconCollections()->get('core');
$icons = $site->icons()->inCollection('core');
```

The typed clients cover all six registered route/method identities in the 7.1.5, 7.0.9 and 6.9.12 inventory. WordPress 7.1.5 exposes icon collections, filtered collection routes and icon detail; 7.0.9 exposes icon list and detail with an older name pattern; 6.9.12 exposes no icon REST routes. An unavailable route raises `wordpresssdk.route.unavailable`; a missing icon or collection raises `wordpresssdk.resource.missing`. Slugs and icon names are validated before network access. `list` forwards the server's advertised pagination/search/context filters; `collection` filtering and collection route are available only where the server advertises them. The client rejects a `collection` filter when the collection route is absent, avoiding an unfiltered result on WordPress 7.0. The SDK preserves the actual page returned by WordPress: the 7.1.5 fixture advertises `per_page` but ignores `per_page=1` on `/icons`, returning all stock icons. `data` retains future fields. `content` is untrusted SVG supplied by the site and should be sanitized in the consumer's rendering context.

The Composer consumer fixture checks the live OPTIONS methods, arguments and schemas for the supported release, independently reads the same REST JSON and compares it to typed SDK records. The WordPress 6.9 fixture asserts route unavailability.
