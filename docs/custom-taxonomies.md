# Custom taxonomy terms (JOOWP-121)

The standalone SDK discovers a taxonomy through `GET wp/v2/taxonomies/{slug}`, reads its advertised `rest_namespace`, `rest_base` and `hierarchical` fields, then verifies that the discovered collection advertises GET through OPTIONS. It does not derive the term route from the taxonomy key. `SiteClient::taxonomy(slug)` returns a `TaxonomyTermsClient` for the live route; each factory call discovers again, so activating or deactivating a plugin is visible without an SDK cache.

```php
$genres = $site->taxonomy('sdk_genre'); // fixture advertises sdk/v1/genres
$parent = $genres->create(new TermWrite(name: 'Fiction'));
$child = $genres->create(new TermWrite(name: 'Science fiction', parent: $parent->id));
$found = $genres->list(['search' => 'fiction']);
$genres->update($child->id, new TermWrite(description: 'Updated'));
$genres->delete($child->id);
```

The client has `create(TermWrite)`, `list(filters)`, `page(filters, number)`, `get(id, context, fields)`, `update(id, TermWrite)`, `replace(id, TermWrite)`, `patch(id, TermWrite)` and `delete(id)`. Reads and writes return `TermRecord`, `Page<TermRecord>` or `TermDeletion`; unknown response fields stay in `TermRecord::additional`. Category terms use the same hierarchical operation implementation. A nonhierarchical taxonomy rejects a `parent` write locally with `wordpresssdk.request.invalid`. WordPress still controls supported filters, validation, permissions and deletion. `list(['offset' => N])` is a single offset window with no page-number navigation; `page()` uses the paginator.

Invalid taxonomy keys fail as `wordpresssdk.request.invalid`. A definition with unsafe or absent route metadata fails as `wordpresssdk.discovery.invalid`. A hidden definition may fail as `wordpresssdk.auth.forbidden` (observed on the disposable fixture); an unadvertised collection yields `wordpresssdk.route.unavailable`. Missing terms and subscriber writes use the shared `wordpresssdk.resource.missing` and `wordpresssdk.auth.forbidden` categories. The SDK does not inspect the WordPress database or send credentials to another origin.

Custom taxonomy routes are plugin-owned and are not rows in the stock WordPress operation ledger. The fixture contract is recorded separately in [`dynamic-taxonomies.json`](../resources/wordpress/dynamic-taxonomies.json): it names both `sdk_genre` (hierarchical, `sdk/v1/genres`) and `sdk_label` (nonhierarchical, `sdk/v1/labels`) and their collection/item methods. The installed Composer consumer compares this manifest to live discovery and OPTIONS, then creates, searches, reads, updates and deletes terms with independent REST readback on WordPress 7.1.5, 7.0.9 and 6.9.12. This proves the fixture routes; arbitrary third-party taxonomy behavior still depends on each site's advertised contract and permissions.
