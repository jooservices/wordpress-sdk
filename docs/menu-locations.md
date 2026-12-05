# Classic menu locations

`$site->menuLocations()` reads theme-registered classic-menu locations through the stock WordPress REST API. The collection is an object keyed by location slug, so `list()` returns an associative array rather than a paginated list. PHP casts numeric-only string keys to integers; each record's `name` keeps the original slug as a string.

```php
$locations = $site->menuLocations()->list();
$header = $site->menuLocations()->get('header');
echo $header->menu; // Assigned classic menu term ID; zero means unassigned.
```

| SDK method | WordPress REST operation | Result |
| --- | --- | --- |
| `list(context)` | `GET /wp/v2/menu-locations` | `array<array-key, MenuLocationRecord>` |
| `get(location, context, fields)` | `GET /wp/v2/menu-locations/{location}` | `MenuLocationRecord` |

`MenuLocationRecord` exposes `name` (the location slug), `description`, `menu` (assigned menu term ID, or zero) and `additional` for extension fields. The SDK checks the response slug against the requested slug or collection key. Sparse `_fields` is available on `get()` and always includes `name` for stable identity. WordPress's generic `_fields` filter on this keyed collection can remove the location keys, so `list()` deliberately reads the full collection. Location slugs can use ASCII letters, digits, underscore and hyphen, matching the stock route pattern.

WordPress requires `edit_theme_options` to read these routes by default. The SDK preserves its permission and missing-location errors. These routes are read-only; assign a menu through `MenuWrite(locations: [...])` on `$site->menus()`. The installed Composer consumer registers a disposable location, assigns a temporary menu, compares both SDK reads with independent REST and verifies permission, missing-resource and cleanup behavior on the supported WordPress versions.
