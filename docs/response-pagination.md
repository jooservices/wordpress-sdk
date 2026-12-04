# Response, field, pagination and error contracts (JOOWP-12)

`SiteClient::request()` remains the raw HTTP boundary and returns `HttpResult` with status, body, headers and request ID. `SiteClient::read()` sends GET and returns `ApiResponse`: decoded JSON in `data`, status, case-insensitive header access and the same request ID. WordPress endpoints may return an object, list, scalar or an empty body, so `data` is deliberately `mixed` (`null` for an empty body). Invalid JSON raises `wordpresssdk.response.invalid`; the exception does not contain the response body. Unknown JSON fields remain in `data` for future WordPress or plugin versions.

```php
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient('https://example.com', credentials: $credentials);
$post = $site->read('wp/v2/posts/42', ['context' => 'edit']);
if (!is_array($post->data) || !is_array($post->data['content'] ?? null)) {
    throw new RuntimeException('The post response has no content object.');
}
$content = RawRenderedField::fromWordPress($post->data['content']);
$storedBlocks = $content->raw;       // null if this context omitted it
$displayHtml = $content->rendered;   // null if this context omitted it
$extra = $content->additional;       // unknown field keys are retained
```

`RawRenderedField` also handles title and excerpt objects. It validates the types of known keys, retains unknown keys in `additional`, and distinguishes omitted `raw` from an empty string. WordPress documents `raw` for edit context and `rendered` for display in its [Posts schema](https://developer.wordpress.org/rest-api/reference/posts/). The SDK never substitutes rendered HTML for stored block markup.

## Collections

`SiteClient::paginate($route, $filters)` returns a `Paginator`. `page($number)` returns a `Page` DTO containing a list of object-shaped items, current number, optional total and totalPages, optional adjacent next/previous page numbers, and the original filters. `pages($maxPages = 1000)` yields pages until the metadata says there is no next page; it throws `wordpresssdk.pagination.limit` before fetching beyond the bound. A caller may choose a smaller or larger positive bound.

```php
$pages = $site->paginate('wp/v2/posts', [
    'status' => 'draft', 'context' => 'edit', 'per_page' => 20,
]);
foreach ($pages->pages() as $page) {
    foreach ($page->items as $post) {
        // $post is an array; inspect fields required by this use case.
    }
}
```

WordPress [documents](https://developer.wordpress.org/rest-api/using-the-rest-api/pagination/) `page`, `per_page` (1–100 on built-in collections), `offset`, `X-WP-Total` and `X-WP-TotalPages`. The SDK also reads `Link` next/prev page numbers when present. Header names are case-insensitive. It validates malformed collection shapes, nonnumeric or overflowing totals, invalid Link page values, nonadjacent links and header/link conflicts with `wordpresssdk.pagination.invalid`. It never follows a Link URL: each request uses the original site and filters plus the validated adjacent page number. The paginator rejects `page` and `offset` inside filters to avoid ambiguous traversal. Nested array filters are encoded with RFC 3986 query encoding; objects, nonfinite floats and excessive nesting are rejected before transport. WordPress's [global parameters](https://developer.wordpress.org/rest-api/using-the-rest-api/global-parameters/) include array-shaped `_fields` and other extensions.

A page can be an empty list, and some extension endpoints omit pagination headers. With neither a valid next Link nor total-page header, `nextPage` is null. Callers needing a guaranteed complete traversal should use an endpoint that supplies reliable pagination metadata. If the collection changes during iteration, WordPress can shift item membership; the SDK does not claim a snapshot.

## Error categories

All failures use `WordPressSdkException::errorCode()`, `getCode()` for an HTTP status where available, and safe context containing the relative route, status and correlation ID. These are stable SDK categories; WordPress `message`, arbitrary response bodies, authorization headers and the underlying transport exception message are excluded. A caller can log `getContext()` or `toLogArray()` through the shared Exceptions redactor.

| Condition | SDK code |
| --- | --- |
| Invalid request/query/body | `wordpresssdk.request.invalid` |
| HTTP 400 or 422 | `wordpresssdk.validation.failed` |
| HTTP 401 | `wordpresssdk.auth.unauthorized` |
| HTTP 403 | `wordpresssdk.auth.forbidden` |
| HTTP 404 with WordPress `rest_no_route` | `wordpresssdk.route.unavailable` |
| Other HTTP 404 | `wordpresssdk.resource.missing` |
| HTTP 429 | `wordpresssdk.rate.limited` |
| HTTP 5xx | `wordpresssdk.server.failed` |
| Other HTTP 4xx | `wordpresssdk.http.failed` |
| PSR-18 transport failure | `wordpresssdk.transport.failed` |
| Malformed success JSON or text field | `wordpresssdk.response.invalid` |
| Malformed pagination or page limit | `wordpresssdk.pagination.invalid` / `wordpresssdk.pagination.limit` |

A 404 is classified using the response's WordPress `code` only when it is valid JSON; malformed error bodies are still categorized by HTTP status. An absent optional capability is represented by `CapabilitySnapshot::allows()` as `false` or `null` according to the [discovery contract](discovery.md); discovery cannot infer permission for every mutating plugin route.

Unit tests cover status/payload/header variants, field hydration, Link and page bounds, query validation and redaction. `make smoke` installs the SDK into a separate Composer consumer, creates two draft posts (one with formatted blocks) on a disposable WordPress site, reads stored and rendered formatting, traverses filtered two-page results, exercises route/resource/validation errors and removes the fixture. CI runs this consumer against WordPress 7.1.5, 7.0.9 and 6.9.12 on PHP 8.5; package checks also run on PHP 8.6.
