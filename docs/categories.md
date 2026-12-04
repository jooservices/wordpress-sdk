# Categories (JOOWP-122)

The standalone SDK uses stock WordPress category REST endpoints. WordPress owns taxonomy storage, capability checks and validation; the SDK only calls HTTP APIs.

```php
use JOOservices\WordPressSdk\Dto\TermWrite;

$parent = $site->categories()->create(new TermWrite(name: 'News'));
$child = $site->categories()->create(new TermWrite(name: 'Local', parent: $parent->id));
$page = $site->categories()->list(['parent' => $parent->id, 'hide_empty' => false]);
$site->categories()->patch($child->id, new TermWrite(description: 'Local stories'));
$site->categories()->delete($child->id);
```

| SDK method | Stock REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/categories` | `Page<TermRecord>` |
| `create(TermWrite)` | `POST /wp/v2/categories` | `TermRecord` |
| `get(id, context, fields)` | `GET /wp/v2/categories/{id}` | `TermRecord` |
| `update(id, TermWrite)` | `POST /wp/v2/categories/{id}` | `TermRecord` |
| `replace(id, TermWrite)` | `PUT /wp/v2/categories/{id}` | `TermRecord` |
| `patch(id, TermWrite)` | `PATCH /wp/v2/categories/{id}` | `TermRecord` |
| `delete(id)` | `DELETE /wp/v2/categories/{id}?force=true` | `TermDeletion` |

`TermWrite` has named fields `name`, `description`, `slug`, `parent` and `meta`; `additional` forwards version-specific fields and rejects duplicates. `TermRecord` types the identity, taxonomy, hierarchy, count, link and metadata. Sparse `_fields` projections retain the ID. `list()` accepts the 12 collection arguments advertised on WordPress 7.1.5, 7.0.9 and 6.9.12: `context`, `exclude`, `hide_empty`, `include`, `order`, `orderby`, `page`, `parent`, `per_page`, `post`, `search`, `slug`. `page()` uses the shared paginator. Delete is permanent because WordPress categories have no Trash state; delete children before parents.

Category metadata is visible or writable only when a site registers the relevant REST meta schema. WordPress may reject invalid parent IDs or deny writes based on role. The installed Composer consumer verifies the seven operations, live advertised arguments, hierarchy, independent REST readback, permission and error cases on the three supported WordPress releases.
