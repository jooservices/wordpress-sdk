# Registered block type reads

JOOWP-21 covers the three WordPress Core REST GET routes for registered block types: the full collection, a namespace collection, and a single block type. WordPress requires a user permitted to edit posts or an enabled custom post type. The SDK uses WordPress REST over HTTP and does not read its database.

```php
$all = $site->blockTypes()->list();
$core = $site->blockTypes()->forNamespace('core');
$paragraph = $site->blockTypes()->get('core', 'paragraph');
$sparse = $site->blockTypes()->get('core', 'paragraph', ['_fields' => 'name,title']);
```

Each result is a `BlockTypeRecord`. The `name` is required and identifies the block as `namespace/name`. The DTO maps the 33 stock schema fields, including nested `attributes`, `supports`, `styles`, `variations`, and asset handles. Unknown registered fields are preserved in `additional`; omitted fields in a sparse response are `null`. Invalid identifiers fail before the HTTP request. Malformed responses raise `wordpresssdk.response.invalid`.

The installed Composer consumer checks the three live OPTIONS contracts, compares SDK results with an independent REST client, verifies sparse projections, missing blocks, and subscriber/anonymous denial. It runs against disposable WordPress 7.1.5, 7.0.9, and 6.9.12. This ticket does not cover patterns, rendering, or synced block CRUD; those have separate tickets.
