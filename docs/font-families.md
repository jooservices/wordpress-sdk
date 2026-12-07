# Font-family REST resource

`$site->fontFamilies()` manages WordPress Font Library family records through the stock REST API. This standalone PHP package does not connect to the WordPress database.

```php
use JOOservices\WordPressSdk\Dto\FontFamilyWrite;
use JOOservices\WordPressSdk\Dto\FontFamilyUpdate;

$family = $site->fontFamilies()->create(new FontFamilyWrite([
    'name' => 'Example Sans',
    'slug' => 'example-sans',
    'fontFamily' => 'Example Sans, sans-serif',
]));
$page = $site->fontFamilies()->list(['include' => [$family->id]]);
$saved = $site->fontFamilies()->get($family->id, 'edit');
$updated = $site->fontFamilies()->update($family->id, new FontFamilyUpdate(['name' => 'Example Sans Updated']));
$deleted = $site->fontFamilies()->delete($family->id);
```

`FontFamilyWrite` requires the `name`, `slug` and `fontFamily` theme.json settings. `FontFamilyUpdate` accepts a nonempty subset of `name`, `fontFamily` and `preview`; WordPress makes the slug immutable after creation. Both DTOs encode the settings to the JSON string required by WordPress's POST handlers. The response is a typed `FontFamilyRecord` with `id`, `settings`, `themeJsonVersion`, `fontFaces` and all original fields in `data`. The SDK preserves WordPress's normalized CSS font-family value. List filters are forwarded, and the record ID is retained in sparse projections. Deletion returns `FontFamilyDeletion` with the previous record when WordPress force deletes it.

Five stock route/method identities are covered on WordPress 7.1.5, 7.0.9 and 6.9.12: list/get/create/POST update/DELETE. The same route advertises PUT and PATCH, but on disposable WordPress 7.1.5 the advertised JSON string returns 400 and an object causes a 500 TypeError in Core; form/query string variants also return 400. These two identities remain unmapped under [JOOWP-184](https://jooservices.atlassian.net/browse/JOOWP-184). The SDK does not silently substitute POST for them. Font-face child routes are covered by [JOOWP-186](font-faces.md).

The Composer consumer fixture checks live OPTIONS, independently reads each created/updated family over REST, verifies permissions and cleans up on all three supported WordPress releases.
