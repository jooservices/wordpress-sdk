# Custom post types, revisions and autosaves (JOOWP-16)

The SDK discovers a custom post type through `GET wp/v2/types/{slug}` and reads its advertised `rest_namespace` and `rest_base`. It never guesses a route from the type name. The advertised collection must expose `GET`. A plugin can therefore use a route such as `sdk/v1/library-items` for the `sdk_book` type. Discovery is live per call, so activating or deactivating a plugin changes the result without a stale SDK cache.

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient('https://example.com', credentials: $credentials);
$route = $site->discovery()->postType('book'); // Inspect the actual REST route.
$books = $site->postType('book');
$book = $books->create(new ContentWrite(title: 'A book', status: 'draft'));
$books->update($book->id, new ContentWrite(content: '<!-- wp:paragraph --><p>Chapter 1</p><!-- /wp:paragraph -->'));
$revisionPage = $books->revisions($book->id)->list(['context' => 'edit']);
$autosave = $books->autosaves($book->id)->create(new ContentWrite(content: 'Working draft'));
$books->delete($book->id, force: true);
```

`postType()` exposes the same typed `create`, `get`, `list`, `page`, `update`, `replace`, `patch` and `delete` methods and `ContentWrite`/`ContentRecord` types as `posts()` and `pages()`. The namespace and base may differ for each plugin and site. The caller needs a registered type with `show_in_rest`; unregistered types or routes return the shared SDK error categories. A type slug must be a lower-case WordPress key of at most 20 characters.

For posts, pages and custom types, `revisions(parentId)` supports `list(filters)`, `get(id, context)` and `delete(id)`; `autosaves(parentId)` supports `list(filters)`, `get(id, context)` and `create(ContentWrite)`. Both return typed `RevisionRecord` values and use `Page<RevisionRecord>` for collections. Revision deletion returns `RevisionDeletion`. The SDK checks the route's live `OPTIONS` methods before each operation. WordPress can return HTTP 200 with `[]` for `OPTIONS` on an absent route; the SDK treats that as no advertised methods and raises `wordpresssdk.route.unavailable`. It preserves 401/403 permission failures and malformed nonempty discovery data as distinct errors.

`get(id)` checks the returned record's ID against the requested ID. Stock WordPress can ignore the ID segment of an autosave item route and return the parent's existing autosave even for a different positive ID. The SDK reports `wordpresssdk.resource.missing` instead of returning the wrong record. This identity check also applies to revision reads, where it protects against mismatched server responses.

WordPress controls authorisation and history support. A custom type may disable revision or autosave endpoints entirely. Stock WordPress may advertise revision `DELETE` but deny it to an administrator through `map_meta_cap`; the SDK forwards that as `wordpresssdk.auth.forbidden`. The test-only `sdk_book` fixture grants a narrow revision delete capability for that type to prove the success path. This policy is not shipped as part of the Composer SDK and must not be copied into production applications without an explicit access-control decision.

The installed-package consumer E2E activates the test plugin on a disposable WordPress site, discovers the nondefault route, creates and updates a book, checks raw Gutenberg markup by SDK and independent REST reads, reads revisions and autosaves, verifies an autosave does not change published content, deletes a revision, checks disabled history routes on another type, and confirms stock revision deletion is denied. It then deletes all created content and deactivates the plugin. CI repeats this against all three supported WordPress versions.

JOOWP-175 separately verifies ten built-in posts/pages history operations: revision collection/detail GET, autosave collection/detail GET and autosave POST for each resource. The installed Composer consumer uses real post and page revisions, checks the live OPTIONS method/schema/argument contract, compares typed results against independent REST reads, preserves Gutenberg raw markup, and verifies autosaves do not change published content. Revision DELETE is advertised by WordPress but remains unmapped: the stock test administrator is denied, so a successful stock behavior contract has not yet been established.
