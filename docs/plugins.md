# WordPress plugins: read operations

JOOWP-154 implements the two Core REST reads: `GET /wp/v2/plugins` and `GET /wp/v2/plugins/{plugin}`. Both require a WordPress account with plugin management permission. The SDK does not read the WordPress database.

```php
$plugins = $site->plugins()->list(['context' => 'edit', 'status' => ['active']]);
$plugin = $site->plugins()->get('classic-editor/classic-editor', 'edit');
```

`list()` returns a list of `PluginRecord` DTOs. The Core collection has no page/per-page arguments; its advertised filters are `context`, `search` and `status`, where `status` is an array of `active` and/or `inactive`. `get()` accepts a URL-safe plugin basename such as `hello` or `classic-editor/classic-editor` and a context (`view`, `embed` or `edit`). The SDK validates the identifier before building the route.

The DTO exposes the twelve Core schema fields: plugin ID, name, status, version, author and author URI, plugin URI, text domain, required WordPress/PHP versions, network-only flag, and raw/rendered description. Fields omitted by a context projection are `null`; extra registered response fields remain in `additional`. Missing plugins and denied reads use the SDK's typed error categories.

JOOWP-155 adds explicit installation through the WordPress.org directory:

```php
use JOOservices\WordPressSdk\Dto\PluginInstall;

$installed = $site->plugins()->install(new PluginInstall('classic-editor', 'active'));
```

The REST route accepts only `slug` and optional `status` (`inactive` by default, or `active`). It does not accept a version. WordPress resolves and downloads the package; the SDK returns a typed `PluginRecord`. An invalid slug is rejected locally, while WordPress decides installation permissions and package availability. A failed request never exposes the raw server error body in the public exception message.

The disposable E2E fixture pins the Classic Editor package to the WordPress.org 1.6.7 archive and verifies its SHA-256 (`4b2b45b19c61f627ff8730222692a691023dea3435b35b8db95a2418b45ece65`) before installation. This pin belongs to the test site, since the production REST API has no version argument. The installed Composer consumer independently reads the installed version and activation status from WordPress, then deactivates and deletes the fixture plugin in `finally` so repeated fixture runs remain independent. No production site is contacted.

JOOWP-156 changes the state of an already installed plugin through all three Core REST aliases:

```php
use JOOservices\WordPressSdk\Dto\PluginStatusWrite;

$active = $site->plugins()->update('classic-editor/classic-editor', new PluginStatusWrite('active'));
$inactive = $site->plugins()->replace('classic-editor/classic-editor', new PluginStatusWrite('inactive'));
$activeAgain = $site->plugins()->patch('classic-editor/classic-editor', new PluginStatusWrite('active'));
```

`update`, `replace` and `patch` use POST, PUT and PATCH respectively. They accept only `active` or `inactive` and return the final `PluginRecord`. The optional context argument controls the response projection. WordPress enforces activation permissions and rejects missing plugins; the SDK maps failures into its stable error categories. Package version upgrades are not supported by these routes.

JOOWP-158 deletes an **inactive** plugin through the Core REST item DELETE route:

```php
$deleted = $site->plugins()->delete('classic-editor/classic-editor', 'edit');
```

The result is a `PluginDeletion` DTO with `deleted === true` and a typed `previous` plugin record. WordPress refuses deletion while the plugin is active and enforces `activate_plugins` and `delete_plugins` permissions. The SDK validates the plugin identifier and confirms the deleted record matches it; malformed results use `wordpresssdk.response.invalid`. The optional context selects the previous-record projection. The installed Composer consumer deletes only the checksum-pinned plugin it just installed, checks independent REST 404 after deletion and confirms preexisting plugins remain unchanged. Its `finally` cleanup still handles a failed test run.

The installed Composer consumer compares reads, installation, status changes and deletion with independent REST responses on disposable WordPress 7.1.5, 7.0.9 and 6.9.12.
