# Application Password authentication (JOOWP-10)

The SDK sends a WordPress Application Password through HTTP Basic authentication. The caller supplies credentials at runtime; the SDK does not read a database, persist secrets or add credentials to a site URL, query, DTO or exception context. Use a dedicated WordPress user with the least capabilities needed, and load the password from the host application's secret store.

```php
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$credentials = new ApplicationPassword($username, $applicationPassword);
$site = new SiteClient('https://example.com', credentials: $credentials);
$result = $site->request('GET', 'wp/v2/users/me');
```

`SiteConfig` requires HTTPS, except when `allowHttp: true` is explicitly set for a loopback disposable test site. WordPress must enable Application Passwords on that site. The SDK's default cURL transport does not follow redirects. For authenticated requests with a caller-supplied PSR-18 transport, the transport must implement `NoRedirectClientInterface` to attest that redirects are disabled; otherwise `SiteClient` rejects it before sending anything. PSR-18 has no standard redirect-control method. A redirected response is returned without following its `Location`, so Authorization is not forwarded to another host.

`CredentialProvider` is the extension point for caller-managed, request-time authorization. Its `authorizationHeader()` method is called only while building a request. The SDK rejects empty values and control characters. Do not log the value or implement the interface with persistent storage. `ApplicationPassword` hides its fields from `var_dump` and JSON output and refuses PHP serialization. As with any PHP object, callers must keep secret-bearing objects out of arbitrary reflection or export tools.

HTTP 401 produces `wordpresssdk.auth.unauthorized`; HTTP 403 produces `wordpresssdk.auth.forbidden`. Other HTTP errors retain `wordpresssdk.http.failed`; transport errors retain `wordpresssdk.transport.failed`. The SDK never copies a WordPress error body or underlying transport exception message into these errors. Detailed WordPress error mapping is planned in JOOWP-12.

Local verification uses a disposable loopback WordPress fixture with administrator and subscriber Application Passwords. Set `JOOWP_TEST_AUTH_URL` and `JOOWP_TEST_AUTH_CREDENTIALS_FILE` (a private JSON file with `admin` and `subscriber` username/password fields), then run `vendor/bin/phpunit tests/Integration/WordPressAuthTest.php --no-coverage`. The integration test creates a draft formatted block post as administrator, reads its raw content back, confirms subscriber 403 and invalid/missing credential 401, then deletes the post. It rejects non-loopback sites. JOOWP-13 will provision this fixture and wire it into CI.
