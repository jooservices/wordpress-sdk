# WordPress search

`$site->search()` reads the stock `GET /wp/v2/search` operation. It returns a `Page<SearchResult>`; each result has an `int|string` ID, nullable `title`, `url`, `type` and `subtype`, plus `additional` for registered extension fields. Nullable fields allow WordPress `_fields` projections. The SDK retains `id` in a nonempty projection so results remain identifiable.

```php
$matches = $site->search()->list([
    'search' => 'release notes',
    'type' => 'post',
    'subtype' => ['post', 'page'],
    'per_page' => 20,
]);

foreach ($matches->items as $hit) {
    echo $hit->title . ' ' . $hit->url . PHP_EOL;
}

$second = $site->search()->page(['search' => 'release notes'], 2);
```

WordPress 7.1.5, 7.0.9 and 6.9.12 advertise exactly eight GET arguments: `context`, `exclude`, `include`, `page`, `per_page`, `search`, `subtype`, and `type`. The SDK forwards them to WordPress, which validates allowed values and permissions. `list()` makes one request and preserves WordPress pagination totals. `page()` uses the shared paginator. `SearchResult::additional` preserves fields added by plugins; the SDK does not guess their schema. Public search exposes only content WordPress permits for that visitor.

The installed Composer consumer verifies the route and arguments with live OPTIONS, finds a published post, compares SDK data with independent REST readback, checks pagination, include/exclude, sparse projection, anonymous/subscriber access and invalid input on all supported WordPress versions. This client is read-only; settings, plugins and themes are separate tickets.
