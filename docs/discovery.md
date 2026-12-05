# Per-site REST and capability discovery (JOOWP-11)

Use `$site->discovery()` to inspect the REST API of that WordPress site. Every call requests live data through the same `SiteClient`, including its Application Password identity. The SDK does not cache discovery data; a new call can reflect newly registered routes or changed permissions and cannot reuse another site or user's result.

```php
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient('https://example.com', credentials: new ApplicationPassword($user, $password));
$discovery = $site->discovery();
$index = $discovery->index();
$siteIndex = $discovery->siteIndex();
$namespaceIndex = $discovery->namespaceIndex('wp/v2');
if ($index->hasNamespace('wp/v2') && $index->hasRoute('wp/v2/posts')) {
    $advertised = $index->advertisedMethods('wp/v2/posts');
}
$options = $discovery->options('wp/v2/posts');
$schema = $options->schema;
$canEditPosts = $discovery->capabilities()->allows('edit_posts');
$readStatus = $discovery->probeRead('wp/v2/users/me');
```

`index()` reads the site's REST root. It returns namespace names and exact registry route patterns with advertised HTTP methods. `options($concreteRoute)` reads an OPTIONS document with advertised methods and recursively normalized schema arrays. Custom HTTP method tokens are retained, including methods such as `X_CUSTOM`; methods are case-sensitive. Numeric JSON schema property names can be accessed with their equivalent integer PHP array keys, such as `$schema['properties'][123]`. An absent or disabled route returns the SDK's HTTP exception, usually status 404. A malformed discovery document raises `wordpresssdk.discovery.invalid` without copying the response body into the error.

`siteIndex()` reads `GET /` and returns an `IndexDocument` with typed site identity (`name`, `description`, `url`, `home`), a `RouteIndex`, and `data` containing every field returned by WordPress, including authentication and route metadata. `namespaceIndex($namespace)` reads `GET /{namespace}` and returns the same document shape with the requested namespace and its complete route metadata. Both methods use the configured REST root and current identity. `data` is a recursively normalized PHP array; it is not a permission-filtered view. Pass a registered namespace such as `wp/v2` or `oembed/1.0`. Invalid namespace syntax or a mismatched/malformed index raises a typed SDK error.

**Advertised is not authorized.** WordPress's [discovery guide](https://developer.wordpress.org/rest-api/using-the-rest-api/discovery/) describes the index, and its [schema guide](https://developer.wordpress.org/rest-api/extending-the-rest-api/schema/) describes OPTIONS. In a local WordPress 7.1.5 test, anonymous, administrator and subscriber received the same POST method in the index and OPTIONS for `wp/v2/posts`, although anonymous POST returned 401 and subscriber POST returned 403. Neither document is a permission-filtered method list. The SDK therefore names these values `advertisedMethods` and never presents them as allowed methods.

`capabilities()` requests `wp/v2/users/me?context=edit` for the active identity and returns its WordPress capability map. `allows($name)` returns true/false when the map was available; it returns null when WordPress refused to reveal the map with 403. For an anonymous 401, it reports no user and false for WordPress capabilities. This reflects the current WordPress user, not a generic plugin route's custom permission callback.

`probeRead($concreteRoute)` performs only GET and reports `Allowed`, `Denied` (401/403), `NotFound` (observed 404) or `Unknown` (for example a redirect). A 404 might hide a resource or mean that a specific item does not exist; it does not prove the route pattern is absent. Other errors propagate. The SDK never sends POST/PUT/PATCH/DELETE merely to test a capability, because those requests can change data. For a mutating operation, the actual SDK call and its 401/403 outcome are the only reliable permission evidence unless WordPress provides a specific safe endpoint.

Discovery is available on normal and alternate REST roots through `SiteConfig`. The route registry may contain regex patterns; pass a concrete relative path when requesting OPTIONS or probing a resource. An explicit cache can be added in a later ticket only if it is scoped by site origin and auth identity and has invalidation rules.

Unit tests cover parsing, malformed data, safe error handling and isolation between two SiteClient instances. The disposable Composer consumer smoke covers administrator and subscriber capability differences and safe GET probes on WordPress 7.1.5, 7.0.9 and 6.9.12. Run `make smoke` for one complete local lifecycle; CI runs all three versions.
