# Typed posts and pages (JOOWP-15)

`SiteClient::posts()` and `SiteClient::pages()` expose the built-in WordPress post and page collection and item routes. Both clients have the same PHP API. The SDK runs outside WordPress and uses the configured REST transport and credentials; it does not use WordPress PHP functions or a database connection. The three supported WordPress versions advertise the same collection `GET`/`POST` and item `GET`/`POST`/`PUT`/`PATCH`/`DELETE` methods in the [versioned contracts](rest-contracts.md). Revisions and autosaves have their own routes; see [custom types and history](custom-types-history.md).

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient('https://example.com', credentials: $credentials);
$blocks = '<!-- wp:paragraph --><p>Hello <strong>WordPress</strong></p><!-- /wp:paragraph -->';
$post = $site->posts()->create(new ContentWrite(
    title: 'Example', content: $blocks, status: 'draft',
));
$edit = $site->posts()->get($post->id, context: 'edit');
assert($edit->content?->raw === $blocks);
$published = $site->posts()->update($post->id, new ContentWrite(status: 'publish'));
$site->posts()->delete($published->id, force: true);
```

`ContentWrite` has explicit `title`, `content`, `excerpt`, `status` and `slug` fields. `title`, `content` and `excerpt` accept a string or a one-key `['raw' => '...']` object. Their bytes are sent in JSON without implicit block formatting or HTML transformation. `additional` forwards other WordPress documented request fields, such as `categories`, `featured_media`, `author`, `template`, `meta` or `parent`; WordPress validates their values and permissions. A duplicate explicit field in `additional`, or a malformed raw text object, fails before the request with `wordpresssdk.request.invalid`. The caller should use the [REST contract](rest-contracts.md) for version-specific accepted fields.

| PHP method | WordPress operation | Result |
| --- | --- | --- |
| `create(ContentWrite)` | collection `POST` | `ContentRecord` |
| `get(id, context, password, excerptLength, fields)` | item `GET` | `ContentRecord` |
| `list(filters)` | collection `GET`, one request; `page` and `offset` filters allowed | `Page<ContentRecord>` |
| `page(filters, number)` | collection `GET`, numbered request; `page` and `offset` filters rejected | `Page<ContentRecord>` |
| `update(id, ContentWrite)` | item `POST` | `ContentRecord` |
| `replace(id, ContentWrite)` | item `PUT` | `ContentRecord` |
| `patch(id, ContentWrite)` | item `PATCH` | `ContentRecord` |
| `delete(id, force)` | item `DELETE` | `ContentDeletion` |

Collection filters are forwarded using the existing [query and pagination rules](response-pagination.md), including `context`, `status`, `search`, `include`, taxonomy filters, `_fields`, `per_page`, `offset` and `page` when valid for the selected operation. The typed client adds `id` to a nonempty `_fields` projection because `ContentRecord` requires identity, while the returned `Page::filters` keeps the caller's original filter values. `page()` uses the shared `Paginator`; `list()` makes exactly one request, so callers can use WordPress's native `offset` argument. `get()` defaults to `view` context; request `edit` to receive `raw` text when WordPress permits it. A sparse `embed` or `_fields` response has absent fields represented by `null`, rather than invented values.

`ContentRecord` exposes typed `id`, `type`, `status`, `slug`, `link`, `title`, `content` and `excerpt`; all other response properties remain in `additional`. `title`, `content` and `excerpt` are `RawRenderedField` values with separate `raw`, `rendered`, `protected` and unknown fields. The SDK never substitutes rendered HTML for stored Gutenberg markup. `ContentDeletion::permanent` distinguishes a permanent removal from Trash and retains the WordPress record. IDs must be positive. Malformed successful responses raise `wordpresssdk.response.invalid`.

The shared [error categories](response-pagination.md) apply: WordPress 400/422 validation failures, 401/403 authentication or permission failures, 404 missing resources and route absence, and transport/server failures use stable SDK codes without exposing credentials or response bodies. WordPress decides whether a particular status transition or field is allowed for the authenticated user.

The unit suite checks DTO validation, route/method mapping, paging, projections, raw text objects and error shapes. The installed Composer consumer in `make smoke` exercises both posts and pages on a disposable WordPress site: draft creation, edit-context raw read, filtered page/list, publish and public HTML formatting, POST/PUT/PATCH, Trash and force delete, typed permission/validation failures, and direct REST reads outside the SDK. JOOWP-174 adds independent live OPTIONS checks for each collection/item method and argument contract and an independent 404 check after permanent deletion. JOOWP-175 checks revision list/detail and autosave create/list/detail on both resources with independent REST readback, raw block markup and unchanged published content. CI repeats that consumer on WordPress 7.1.5, 7.0.9 and 6.9.12. The operation ledger maps 14 stock CRUD identities to JOOWP-174 and ten history read/create identities to JOOWP-175. Revision DELETE remains unmapped while stock WordPress denies it to the fixture administrator; see [custom types and history](custom-types-history.md).
