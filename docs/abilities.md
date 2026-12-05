# WordPress Abilities REST API

`SiteClient::abilities()` accesses Abilities exposed by WordPress through
`/wp-abilities/v1`. The SDK runs outside WordPress; it does not register or
implement abilities on the site. Registration belongs to WordPress core or a
site plugin. Only abilities whose `show_in_rest` metadata permits REST access
are visible. WordPress applies its own authentication and ability permission
callback to each request.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\AbilityInput;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient(
    new SiteConfig('https://example.com'),
    credentials: new ApplicationPassword($username, $applicationPassword),
);
$abilities = $site->abilities();
$page = $abilities->list(1, ['category' => 'site', 'per_page' => 10]);
$ability = $abilities->get('core/get-site-info');
$categories = $abilities->categories();
$category = $abilities->getCategory('site');
$result = $abilities->run('core/get-site-info');
// The following Ability exists only in the disposable SDK test fixture.
$writeResult = $abilities->run('joowp/echo', AbilityInput::of(['key' => 'sample', 'text' => 'Hello']));
```

`list()` and `categories()` return typed `Page` objects with total counts,
navigation, and typed `AbilityRecord` or `AbilityCategoryRecord` items.
`get()` and `getCategory()` return the corresponding record. Each record
exposes common fields and its complete `data` array so future WordPress
metadata can be read without a package release. List filters and detail query
arguments pass through to WordPress. The caller supplies a positive page
number as the first argument; `page` must not also appear in filters.

`run($name, $input)` reads the current ability metadata, then uses the verb
required by WordPress: GET for `readonly`, DELETE for both `destructive` and
`idempotent`, POST otherwise. GET and DELETE transmit `input` as query data;
POST transmits it in a JSON body. This costs one metadata GET before execution
so the method follows the currently installed ability. `runWithMethod()`
allows a caller to choose a method explicitly and returns an `ApiResponse`
with the unmodified WordPress JSON result. WordPress advertises GET, POST,
PUT, PATCH and DELETE on the run route, but its controller rejects a method
that does not match the ability annotations with HTTP 405. In the audited
WordPress versions, PUT and PATCH are advertised yet always rejected. The SDK
preserves that rejection as `WordPressSdkException` with HTTP status 405.
`AbilityInput::of()` is the typed input envelope; its value is intentionally
schema-specific and is validated by WordPress against that Ability's
`input_schema`. `ApiResponse` is the typed output envelope; its `data` keeps
the provider-defined JSON shape rather than inventing a universal result type.

The audited baseline is WordPress 7.1.5, 7.0.9 and 6.9.12. The `meta` list
filter is available in 7.1.5 and must not be assumed on older releases.
On 7.0.9, an ability without `meta.show_in_rest: true` is absent from REST;
the fixture sets this explicitly on every public ability rather than relying
on version defaults.
The available abilities and categories depend on installed site code and
the authenticated user's permissions. No SDK DTO implies that an ability
exists on every site.

The unit test is `tests/Unit/AbilitiesClientTest.php`. The installed Composer
consumer calls `tools/abilities-fixture.php` against each disposable WordPress
version. A disposable MU plugin registers public, hidden, read, write and
delete abilities. The E2E reads OPTIONS contracts, compares SDK records with
independent REST responses, writes a formatted string through the SDK, reads
the persisted value independently, deletes it, and checks role and method
restrictions. The fixture is mounted only in the disposable Docker stack.
