# Installed theme reads

`SiteClient::themes()` reads the two stock WordPress Core REST routes for installed themes. It does not install, activate, update or remove themes.

```php
$themes = $site->themes()->list();
$active = $site->themes()->list(['status' => ['active']]);
$theme = $site->themes()->get('twentytwentysix');
$sparse = $site->themes()->get('twentytwentysix', ['_fields' => 'stylesheet,status']);
```

Each result is a `ThemeRecord`. `stylesheet` is required; known optional fields are typed as strings, booleans, `RawRenderedField` values, or structured arrays. `tags` retains its WordPress `raw` list and `rendered` string. `themeSupports`, default template types and areas retain their WordPress maps/lists. Fields omitted by a sparse projection are `null`; unknown registered fields are preserved in `additional`. Malformed responses raise `wordpresssdk.response.invalid`. Invalid stylesheet path identifiers raise `wordpresssdk.request.invalid` before a request is sent.

WordPress permissions apply: a site administrator can read all installed themes; a subscriber and an anonymous client cannot read them. WordPress may permit a user with `edit_posts` to read the active theme; the SDK does not widen permissions. The collection's stock filter is `status` (`active` or `inactive`). No collection pagination is advertised. The installed Composer consumer checks live OPTIONS contracts, independent raw REST output, permissions, missing themes and sparse projections on WordPress 7.1.5, 7.0.9 and 6.9.12.
