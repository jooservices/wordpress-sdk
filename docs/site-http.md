# SiteClient HTTP boundary (JOOWP-9)

`SiteClient` accepts a site URL or immutable `SiteConfig`. It performs public REST requests with `request(method, route, query, body)` and returns an SDK `HttpResult` DTO with status, raw body, headers and a generated correlation ID. WordPress JSON/field mapping, pagination and specific error categories belong to JOOWP-12; authentication belongs to JOOWP-10. This API currently supports unauthenticated reads and raw request execution only. Do not send credentials through its query or body parameters.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient(new SiteConfig('https://example.com/blog'));
$result = $site->request('GET', 'wp/v2/posts', ['per_page' => 1]);
$posts = json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);
```

`SiteConfig` requires HTTPS for normal sites and rejects credentials, query and fragment in the site URL. HTTP requires `allowHttp: true` and a loopback host, for disposable tests only. A subdirectory site resolves `/blog/wp-json/` by default. For alternate permalink structures, `SiteClient::withDiscovery($config, $psr18Client)` reads the WordPress `Link: <...>; rel="https://api.w.org/"` header from a HEAD request and accepts only a same-origin REST root, including `?rest_route=/`. Two SiteClient instances keep separate configuration and transports.

The default transport is the released JOOservices Client using cURL; `ext-curl` is needed for default network requests. Its total and connect timeouts default to 30 and 10 seconds and can be changed on `SiteConfig`. Redirect following is disabled. `retryAttempts` defaults to 1; when raised, only GET, HEAD and OPTIONS can retry on the shared Client's configured transient statuses. POST, PUT, PATCH and DELETE are never retried by this SDK configuration. A caller-injected PSR-18 client can implement its own timeout and redirect behavior; PSR-18 provides no portable way for the SDK to override those settings. The SDK currently injects no credentials into this client. JOOWP-10 must keep credentialed requests on a transport whose redirects are controlled.

The SDK generates an `X-Correlation-ID` for each request. Transport and HTTP failures use `WordPressSdkException` with stable generic codes and safe route/status/request ID context; raw response bodies and underlying exception messages are not copied into SDK errors. More precise WordPress error mapping remains JOOWP-12. Routes must be relative and cannot contain traversal or query syntax; query values use RFC 3986 encoding. JSON bodies preserve Unicode and slashes.

Run `make precheck` and `make verify` for unit and local HTTP safety integration. The latter starts and cleans up a loopback PHP server to test timeout, safe retry and redirect behavior. To additionally read a disposable WordPress site, set `JOOWP_TEST_URL` to its loopback HTTP URL and optionally `JOOWP_TEST_PLAIN_URL` to a plain-permalink loopback site, then run `vendor/bin/phpunit --testsuite Integration --no-coverage`. The test rejects non-loopback hosts. Local verification used WordPress 7.1.5 on `127.0.0.1:18485`; the URL is a developer fixture, not a public endpoint or a CI guarantee. JOOWP-13 will provision and wire a fresh WordPress site in CI.
