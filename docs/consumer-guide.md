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

The application-password factory disables automatic redirects so credentials and request bodies cannot be forwarded to a redirected origin or downgraded to HTTP. If you inject your own PSR-18 client through the constructor or `withDiscovery()`, configure it to reject redirects and preserve TLS verification. An HTTP error keeps its status category even when a proxy returns HTML instead of WordPress JSON; the response body is not copied into the exception message.

`request()` accepts a relative REST route, scalar query values, and an optional array JSON body. It returns `RestResponse` (an `ApiResponse`) with `status`, decoded JSON `data`, `headers`, `total()` and `totalPages()`. `data` can be an object array, list, scalar or `null`; validate the shape before reading resource fields. An empty HTTP body becomes `[]`. Header names are case insensitive. It throws `WordPressSdkException` for invalid routes or bodies, transport failures, invalid JSON and HTTP errors. Inspect `errorCode()` for the stable category. Gutenberg block markup is passed in the body and preserved by JSON encoding.

For a paginated collection, use the shared paginator. Filters, including `search`, `status`, `context` and `per_page`, are sent on every page; pass the page number to `page()`, not in the filters. The paginator rejects both `page` and `offset` filters because `offset` would make successive page requests return the same slice. `pages()` starts at page 1 and stops at the final page. `Page` exposes `items`, `number`, optional `total` and `totalPages`, `nextPage`, `previousPage` and the original filters. A missing total header is represented by `null`; an invalid header or link raises `wordpresssdk.pagination.invalid`. Individual items are decoded arrays until a resource-specific DTO is available.

```php
$posts = $client->paginator('wp/v2/posts', ['per_page' => 10, 'search' => 'example']);
foreach ($posts->pages() as $page) {
    foreach ($page->items as $post) {
        echo $post['id'] . PHP_EOL;
    }
}
```

`RawRenderedField::fromWordPress($post['content'])` models content returned by WordPress. `raw` is optional because the public `view` context may omit it; `rendered` and `protected` are optional for the same reason. A present field with an invalid type raises `wordpresssdk.response.invalid`. Unknown keys are kept in `additional`.

HTTP errors have stable SDK categories: `wordpresssdk.validation.failed` (400/422), `wordpresssdk.auth.unauthorized` (401), `wordpresssdk.auth.forbidden` (403), `wordpresssdk.route.unavailable` (404 with WordPress `rest_no_route`), `wordpresssdk.resource.missing` (other 404), `wordpresssdk.rate.limited` (429), `wordpresssdk.server.failed` (5xx), and `wordpresssdk.api.failed` (other 4xx). Transport errors use `wordpresssdk.transport.failed`. Exception context includes only the relative route, numeric status and WordPress error code when supplied; it excludes request credentials, body and response message.

`discovery()->index()` reads the live REST index and returns `RestIndex` with advertised namespaces and routes. `hasNamespace()` and `hasRoute()` check that snapshot. `discovery()->inspect('wp/v2/posts')` sends an `OPTIONS` request and returns `RouteCapability`: `registeredMethods` are the route methods reported by WordPress, `allowedMethods` come from the response's `Allow` header for this identity, `deniedMethods()` computes the difference, and `allows('POST')` checks one method. `schema` contains the raw route schema when WordPress supplies one. Status can be `available`, `unavailable`, `forbidden`, or `unauthorized`. An absent route may return HTTP 200 with an empty array; the SDK reports that as `unavailable`. Discovery makes a fresh request each time, so use the result for the current site and identity; it does not grant permissions or guarantee a later write succeeds. Other HTTP errors and malformed discovery responses still raise `WordPressSdkException`.

`inspect()` accepts either `wp/v2/posts` or the concrete `/wp/v2/posts` key returned by the index.

Resource-specific resource DTOs and media upload are planned and are not in the current public API.
