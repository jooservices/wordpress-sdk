# WordPress plugins: read operations

JOOWP-154 implements the two Core REST reads: `GET /wp/v2/plugins` and `GET /wp/v2/plugins/{plugin}`. Both require a WordPress account with plugin management permission. The SDK does not read the WordPress database.

```php
$plugins = $site->plugins()->list(['context' => 'edit', 'status' => ['active']]);
$plugin = $site->plugins()->get('classic-editor/classic-editor', 'edit');
```

`list()` returns a list of `PluginRecord` DTOs. The Core collection has no page/per-page arguments; its advertised filters are `context`, `search` and `status`, where `status` is an array of `active` and/or `inactive`. `get()` accepts a URL-safe plugin basename such as `hello` or `classic-editor/classic-editor` and a context (`view`, `embed` or `edit`). The SDK validates the identifier before building the route.

The DTO exposes the twelve Core schema fields: plugin ID, name, status, version, author and author URI, plugin URI, text domain, required WordPress/PHP versions, network-only flag, and raw/rendered description. Fields omitted by a context projection are `null`; extra registered response fields remain in `additional`. Missing plugins and denied reads use the SDK's typed error categories.

Install, activation/status changes and deletion belong to JOOWP-155, JOOWP-156 and JOOWP-158, respectively. The installed Composer consumer compares collection, item and filters with independent REST reads on disposable WordPress 7.1.5, 7.0.9 and 6.9.12.
