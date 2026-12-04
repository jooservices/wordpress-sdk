# Consumer guide

Install with Composer on PHP 8.5 or newer. `withApplicationPassword()` discovers the site REST root through the WordPress `Link` header. It works with both `/wp-json/` and `?rest_route=/` sites. The plain constructor accepts a PSR-18 client and uses the conventional `/wp-json/` root unless the `SiteConfig` is given a discovered root.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;

$config = new SiteConfig('https://example.com');
$client = SiteClient::withApplicationPassword($config, $username, $applicationPassword);
$response = $client->request('GET', 'wp/v2/posts', ['per_page' => 5]);
```

Get the application password from a secret store or environment. The account needs the WordPress capability for each operation. For a disposable local fixture only, use `new SiteConfig('http://127.0.0.1:18485', allowHttp: true)`.

For credentials that rotate while the client is running, implement `CredentialProvider::credentials()` and use `SiteClient::withCredentialProvider($config, $provider)`. Return `['username' => $name, 'password' => $applicationPassword]`; the provider is called for each request. Keep the secret in your own secret store and avoid logging the returned array. `withApplicationPassword()` is the convenience method for a fixed credential pair. The SDK never puts authentication credentials into `SiteConfig` or its DTOs. A WordPress API that issues an application password can return that newly issued secret as response data; treat that specific API response as sensitive and do not serialize it to logs.

```php
use JOOservices\WordPressSdk\Auth\CredentialProvider;

$provider = new class implements CredentialProvider {
    public function credentials(): array
    {
        return [
            'username' => getenv('WP_USER') ?: '',
            'password' => getenv('WP_APPLICATION_PASSWORD') ?: '',
        ];
    }
};
$client = SiteClient::withCredentialProvider(new SiteConfig('https://example.com'), $provider);
```

`SiteConfig` is immutable and scoped to one site. The application-password factory uses a 30-second total timeout and a 10-second connection timeout by default. Set `timeoutSeconds` and `connectTimeout` to positive finite values for a slower or faster site. Requests are not retried by default. To retry transient 408, 425, 429 and 5xx responses, set `retryAttempts` above one; only GET, HEAD and OPTIONS are eligible. POST, PUT, PATCH and DELETE are never retried automatically. Each request carries a random `X-Correlation-ID`; SDK error context includes the same ID as `request_id` so a failure can be matched to server logs without exposing the URL or credentials.

```php
$config = new SiteConfig('https://example.com', timeoutSeconds: 15.0, connectTimeout: 5.0, retryAttempts: 2);
```

The application-password factory disables automatic redirects so credentials and request bodies cannot be forwarded to a redirected origin or downgraded to HTTP. If you inject your own PSR-18 client through the constructor or `withDiscovery()`, configure it to reject redirects and preserve TLS verification. An HTTP error keeps its status category even when a proxy returns HTML instead of WordPress JSON; the response body is not copied into the exception message. Transport and REST-root discovery failures expose stable SDK error codes without chaining the raw transport exception: some PSR-18 implementations include URL, query or Authorization data in their error message. Use the transport's own protected diagnostics when the underlying connection detail is needed.

The application-password signer refuses to attach Authorization to a request outside the configured site's origin. Plain HTTP is permitted only when explicitly opted in for `localhost`, `127.0.0.1` or `[::1]` disposable fixtures. Invalid credentials fail with a generic message; a credential-provider exception is converted to `wordpresssdk.auth.providerfailed` without chaining its potentially sensitive cause. WordPress 401 and 403 remain distinct as `wordpresssdk.auth.unauthorized` and `wordpresssdk.auth.forbidden`.

`request()` accepts a relative REST route, scalar or nested-array query values, and an optional array JSON body. Nested filters such as `include` and advanced taxonomy terms are encoded as WordPress-style bracketed query keys. Objects, resources, non-finite floats and query nesting deeper than 32 levels fail before any network request. It returns `RestResponse` (an `ApiResponse`) with `status`, decoded JSON `data`, `headers`, `total()` and `totalPages()`. `data` can be an object array, list, scalar or `null`; validate the shape before reading resource fields. An empty HTTP body becomes `[]`. Header names are case insensitive. It throws `WordPressSdkException` for invalid routes or bodies, transport failures, invalid JSON and HTTP errors. Inspect `errorCode()` for the stable category. Gutenberg block markup is passed in the body and preserved by JSON encoding.

For a paginated collection, use the shared paginator. Filters, including `search`, `status`, `context` and `per_page`, are sent on every page; pass the page number to `page()`, not in the filters. The paginator rejects both `page` and `offset` filters because `offset` would make successive page requests return the same slice. `pages()` starts at page 1 and stops at the final page, with a default limit of 1,000 pages; pass `pages(maxPages: 5000)` when an explicitly larger traversal is intended. Reaching the limit while WordPress still advertises another page raises `wordpresssdk.pagination.limit`. `Page` exposes `items`, `number`, optional `total` and `totalPages`, `nextPage`, `previousPage` and the original filters. A missing total header is represented by `null`; an invalid header or link, including a link that skips a page, raises `wordpresssdk.pagination.invalid`. The generic paginator keeps decoded item arrays. `posts()->page()` and `pages()->page()` map their items to `ContentRecord` DTOs.

```php
$posts = $client->paginator('wp/v2/posts', ['per_page' => 10, 'search' => 'example']);
foreach ($posts->pages() as $page) {
    foreach ($page->items as $post) {
        echo $post['id'] . PHP_EOL;
    }
}
```

`RawRenderedField::fromWordPress($post['content'])` models content returned by WordPress. `raw` is optional because the public `view` context may omit it; `rendered` and `protected` are optional for the same reason. A present field with an invalid type raises `wordpresssdk.response.invalid`. Unknown keys are kept in `additional`.

HTTP errors have stable SDK categories: `wordpresssdk.validation.failed` (400/422), `wordpresssdk.auth.unauthorized` (401), `wordpresssdk.auth.forbidden` (403), `wordpresssdk.route.unavailable` (404 with WordPress `rest_no_route`), `wordpresssdk.resource.missing` (other 404), `wordpresssdk.rate.limited` (429), `wordpresssdk.server.failed` (5xx), and `wordpresssdk.api.failed` (other 4xx). Transport errors use `wordpresssdk.transport.failed`. Exception context includes only the relative route, correlation request ID, numeric status and WordPress error code when supplied; it excludes request credentials, body and response message.

`discovery()->index()` reads the live REST index and returns `RestIndex` with advertised namespaces and routes. `hasNamespace()` and `hasRoute()` check that snapshot. `discovery()->inspect('wp/v2/posts')` sends an `OPTIONS` request and returns `RouteCapability`: `registeredMethods` are the route methods reported by WordPress, `allowedMethods` come from the response's `Allow` header for this identity, `deniedMethods()` computes the difference, and `allows('POST')` checks one method. `schema` contains the raw route schema when WordPress supplies one. Status can be `available`, `unavailable`, `forbidden`, or `unauthorized`. An absent route may return HTTP 200 with an empty array; the SDK reports that as `unavailable`. Discovery makes a fresh request each time, so use the result for the current site and identity; it does not grant permissions or guarantee a later write succeeds. Other HTTP errors and malformed discovery responses still raise `WordPressSdkException`.

`inspect()` accepts either `wp/v2/posts` or the concrete `/wp/v2/posts` key returned by the index.

## Posts and pages

`posts()` and `pages()` expose typed clients for the built-in content routes. `ContentWrite` accepts a string or `['raw' => '...']` for `title`, `content` and `excerpt`; `status` and `slug` are strings. The raw object form follows WordPress's write contract and preserves Gutenberg markup. An object must contain only the string `raw` field; malformed objects fail with `wordpresssdk.request.invalid` before the request. Use `additional` for WordPress type-specific fields such as `categories`, `tags`, `sticky`, `parent`, `menu_order`, `meta`, dates and template. The SDK sends those fields unchanged in JSON, and WordPress validates their schema and permissions. A duplicate common field in `additional` fails before the request. `ContentRecord` has typed `id`, `type`, optional `status`, `slug`, `link`, and `RawRenderedField` values for title, content and excerpt. `additional` preserves every other returned field, including custom registered fields. A malformed known field raises `wordpresssdk.response.invalid`.

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;

$post = $client->posts()->create(new ContentWrite(
    title: 'Xin chào',
    content: '<!-- wp:paragraph --><p>Xin chào</p><!-- /wp:paragraph -->',
    status: 'draft',
    additional: ['categories' => [3]],
));
$editing = $client->posts()->get($post->id, 'edit');
$rawBlocks = $editing->content?->raw;
$published = $client->posts()->update($post->id, new ContentWrite(status: 'publish')); // POST
$client->posts()->replace($post->id, new ContentWrite(title: 'New title')); // PUT
$client->posts()->patch($post->id, new ContentWrite(excerpt: 'Short summary')); // PATCH
$matching = $client->posts()->page(['include' => [$post->id], 'status' => 'publish']);
$deleted = $client->posts()->delete($post->id, force: true);
```

The same methods are available through `pages()`; its `additional` fields can include `parent` and `menu_order`. `page(filters, number)` returns a `Page<ContentRecord>` with one page of results and supports sequential pagination. `list(filters)` makes one collection request and accepts WordPress `page` and `offset` filters, including combinations that cannot be traversed safely by `Paginator`; it returns the same typed `Page` shape. If `_fields` projects a collection to selected fields, the typed client adds `id` to the outgoing string or array projection because every `ContentRecord` requires it; `Page::filters` retains the caller's original selection. `delete()` without `force` moves content to Trash on a normal WordPress site; with `force: true`, WordPress permanently removes it. `ContentDeletion` reports the actual `permanent` result and previous/trashed `record`. Deleting an already trashed item without `force` returns WordPress HTTP 410 (`rest_already_trashed`); use `force: true` to remove it permanently. API errors keep the shared stable categories. The default `get()` context is `view`; request `edit` to obtain `raw` fields with an identity authorized to edit the content. `get(id, context, password, excerptLength, fields)` exposes the item GET parameters documented by WordPress; `id` is already carried in the path. Use named arguments for optional values. A `fields` string or array projection also includes `id` in the outgoing request so the typed record remains valid.

To select a non-default `template`, pass its slug through `ContentWrite(additional: ['template' => 'your-template.php'])`; the target WordPress site must register that template for the post type. WordPress rejects an unknown slug. Pass an empty string to restore the default template. The Composer consumer E2E exercises `replace()` and `patch()` with a template registered only on its disposable test site and checks the actual public HTML after each write.

## Custom post types and content history

`postType('your_type')` reads `/wp/v2/types/{slug}` and uses the advertised `rest_namespace` and `rest_base`. It checks the collection route through `OPTIONS` before returning a typed `PostTypeClient`. It supports the same content methods and DTOs as posts and pages. The type must be exposed through REST, and its namespace/base must be static route segments. A missing route raises `wordpresssdk.route.unavailable`; malformed route metadata raises `wordpresssdk.discovery.invalid`. The SDK does not infer a route from the type slug.

```php
$books = $client->postType('sdk_book');
$book = $books->create(new ContentWrite(title: 'Book', status: 'draft'));
$books->update($book->id, new ContentWrite(content: 'Updated'));
$revisions = $books->revisions($book->id)->list(['context' => 'edit']);
$autosave = $books->autosaves($book->id)->create(new ContentWrite(content: 'Work in progress'));
```

`revisions(parentId)` and `autosaves(parentId)` also work on `posts()` and `pages()`. Both expose typed `list(filters)` and `get(id, context)` returning `RevisionRecord` values. `autosaves()->create(ContentWrite)` creates an autosave without publishing it. `revisions()->delete(id)` requests permanent revision deletion and returns a `RevisionDeletion` when WordPress permits it. Stock WordPress denies revision deletion for this fixture identity even when `OPTIONS` advertises DELETE; the SDK preserves the 403 and WordPress error code. The test-only custom-type plugin grants a scoped capability to verify the success path; consumers must not assume their site permits deletion. Each call checks its concrete route and method. A type without history controllers yields `wordpresssdk.route.unavailable`.

## Media

`media()` exposes typed attachment reads, writes and image actions. Upload a PSR-7 stream with `uploadStream()` or in-memory bytes with `uploadBytes()`. The default sends a binary body with `Content-Type` and `Content-Disposition`; pass `multipart: true` for a multipart file upload. The SDK copies the current stream position into an owned, seekable request body and restores the source cursor when the source supports seeking. A nonseekable source is consumed once. `maxBytes` optionally rejects oversized content locally before any HTTP request; the site may enforce a stricter limit. Use `MediaWrite` for alt text, parent post, title, caption, description and site-specific registered fields in `additional`. Title, caption and description accept either a string or `['raw' => '...']`; malformed text objects fail before any request. Both upload modes and all three item write verbs are checked with raw text objects against WordPress.

```php
use JOOservices\WordPressSdk\Dto\MediaWrite;

$image = $client->media()->uploads()->uploadBytes(
    file_get_contents('/path/to/image.png'),
    'image.png',
    'image/png',
    new MediaWrite(altText: 'Descriptive alternative text', post: $post->id),
);
$client->media()->update($image->id, new MediaWrite(altText: 'Updated description'));
$client->media()->postProcess($image->id);
$client->media()->delete($image->id);
```

`list()` and `page()` return `Page<MediaRecord>`; `get(id, context, fields)` returns one record and accepts a string or array `_fields` projection while retaining the required ID. `update()`, `replace()` and `patch()` use WordPress's POST, PUT and PATCH item methods. `edit(id, edits)` sends WordPress image-edit arguments (`src` plus `modifiers` with `flip`, `rotate` or `crop`, optional metadata, or deprecated crop/rotation coordinates) and may return a new attachment ID. `postProcess(id)` requests `create-image-subsizes`. `delete()` defaults to `force: true` because stock attachments do not support Trash. `force: false` preserves WordPress's `rest_trash_not_supported` error as `wordpresssdk.resource.trashunsupported`; a successful force deletion returns `MediaDeletion` with the previous record. An invalid filename, MIME type, empty body, or locally oversized body fails before network. Server upload failures carry a stable `wordpresssdk.upload.*` category and the WordPress error code when available.

WordPress 7.1+ advertises URL-based sideloading through `createFromUrl(url, metadata)`. The site must be able to fetch the supplied HTTP(S) URL; this variant is not yet proven by consumer E2E. For binary uploads, metadata is sent in URL query parameters because the body is the asset bytes; avoid putting private text in those fields if site or proxy URL logs are retained. Uploaded assets, metadata, editing and deletion are verified independently against a disposable WordPress site in integration and consumer E2E tests. Complete argument combinations and all supported-version behavior remain open in the operation ledger.

The current typed model covers common fields and preserves other fields in `additional`. Per-argument and permission behavior across every WordPress version still need operation-level validation. Other resource clients remain planned.
