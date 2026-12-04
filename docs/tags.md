# Tags (JOOWP-120)

The standalone SDK uses stock WordPress tag REST endpoints. Tags are nonhierarchical; `TagWrite` has no parent field. WordPress owns storage, capabilities and validation.

```php
use JOOservices\WordPressSdk\Dto\TagWrite;

$tag = $site->tags()->create(new TagWrite(name: 'Release notes'));
$matches = $site->tags()->list(['search' => 'Release', 'per_page' => 10]);
$site->tags()->patch($tag->id, new TagWrite(description: 'Product updates'));
$site->tags()->delete($tag->id);
```

| SDK method | Stock REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/tags` | `Page<TermRecord>` |
| `create(TagWrite)` | `POST /wp/v2/tags` | `TermRecord` |
| `get(id, context, fields)` | `GET /wp/v2/tags/{id}` | `TermRecord` |
| `update(id, TagWrite)` | `POST /wp/v2/tags/{id}` | `TermRecord` |
| `replace(id, TagWrite)` | `PUT /wp/v2/tags/{id}` | `TermRecord` |
| `patch(id, TagWrite)` | `PATCH /wp/v2/tags/{id}` | `TermRecord` |
| `delete(id)` | `DELETE /wp/v2/tags/{id}?force=true` | `TermDeletion` |

`TagWrite` names `name`, `description`, `slug` and `meta`; `additional` forwards WordPress arguments such as item `id` and rejects duplicates. It rejects `parent` because stock tags have no hierarchy. `TermRecord` types identity, taxonomy, count, link and metadata, retains unknown fields, and has a null parent for tag responses. Sparse `_fields` projections preserve the ID. The 12 collection arguments advertised on WordPress 7.1.5, 7.0.9 and 6.9.12 are `context`, `exclude`, `hide_empty`, `include`, `offset`, `order`, `orderby`, `page`, `per_page`, `post`, `search` and `slug`. The SDK forwards filters without inventing defaults. `page()` uses the shared paginator and rejects an `offset` filter; use `list(['offset' => N])` for one offset window. An offset window has no page-number next/previous navigation in `Page`, even if WordPress emits offset-based Link headers.

Tag deletion is permanent because stock tags have no Trash state. WordPress decides which roles may write and which metadata is registered for REST. The installed Composer consumer checks live OPTIONS, every route/method identity, each collection filter, independent REST state readback, permission and validation errors, and cleanup on each supported WordPress release.
