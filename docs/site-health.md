# Site Health diagnostics (JOOWP-177)

`SiteClient::siteHealth()` exposes the seven read-only operations in WordPress's `wp-site-health/v1` REST namespace. The SDK runs outside WordPress, uses the configured HTTP client and Application Password credentials, and does not read the WordPress database directly. These seven routes are advertised by stock WordPress 7.1.5, 7.0.9 and 6.9.12 in the [versioned REST contracts](rest-contracts.md).

```php
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Security\ApplicationPassword;

$username = getenv('WP_USERNAME') ?: throw new RuntimeException('WP_USERNAME is required');
$applicationPassword = getenv('WP_APPLICATION_PASSWORD') ?: throw new RuntimeException('WP_APPLICATION_PASSWORD is required');
$credentials = new ApplicationPassword($username, $applicationPassword);
$site = new SiteClient('https://example.com', credentials: $credentials);
$health = $site->siteHealth();
$sizes = $health->directorySizes();
$totalBytes = $sizes->components['total_size']['raw'] ?? 0;
if (is_int($totalBytes) && $totalBytes > 0) {
    echo $totalBytes;                 // Total installation size, in bytes.
}
print_r($sizes->components);         // Named size components, including total_size.

$result = $health->authorizationHeader();
echo $result->label;
echo $result->status;                // WordPress's diagnostic rating, not proof of header validity.
print_r($result->data);             // Complete WordPress response, including extensions.
```

The authorization-header diagnostic compares against WordPress's own test credentials. It can return `recommended` with valid Application Password credentials even when authentication succeeds.

The six diagnostic methods are `authorizationHeader()`, `backgroundUpdates()`, `dotOrgCommunication()`, `httpsStatus()`, `loopbackRequests()` and `pageCache()`. Each returns a `SiteHealthDiagnostic` with typed `test`, `label`, `status`, `description`, `actions` and `badge`, plus the complete server `data`. `directorySizes()` returns `SiteHealthDirectorySizes` with the raw byte count, named component objects and the complete server response. Component names and diagnostic ratings can depend on the installation and runtime; consumers should use the returned values rather than assume a fixed health score.

WordPress decides who may run these checks. The SDK preserves its 401/403 errors as `wordpresssdk.auth.unauthorized` and `wordpresssdk.auth.forbidden`; malformed successful responses become `wordpresssdk.response.invalid`. The consumer E2E checks the live `OPTIONS` methods, arguments and available schemas; compares each typed result with an independent REST call; checks lower-role access; and runs on all three supported WordPress versions. The `directory-sizes` GET can store WordPress's `dirsize_cache` transient when the top-level path is not already cached.
