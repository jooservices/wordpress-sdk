# JOOservices WordPress SDK

Standalone PHP 8.5+ Composer package for applications that will talk to WordPress through its APIs. It has no runtime dependency on WordPress or its database. The project is developed under [JOOWP-1](https://jooservices.atlassian.net/browse/JOOWP-1) and is licensed under MIT.

The package foundation is tracked in [JOOWP-7](https://jooservices.atlassian.net/browse/JOOWP-7). JOOWP-9 adds REST request execution through `SiteClient`; JOOWP-10 adds caller-supplied WordPress Application Password authentication. JOOWP-12 provides decoded responses, pagination and detailed error categories. JOOWP-15 adds typed posts and pages clients; JOOWP-174 verifies their 14 stock CRUD operations across the supported WordPress versions, and JOOWP-175 verifies ten stock revision/autosave read/create operations. JOOWP-16 adds discovered custom post type routes, revisions and autosaves. JOOWP-17 adds media uploads and attachment/image operations. JOOWP-177 adds typed Site Health reads for seven stock diagnostics. JOOWP-178 adds typed widget-type discovery, encoding and rendering for four stock operations. JOOWP-180 adds typed widget CRUD for seven stock operations. JOOWP-181 adds typed sidebar reads and widget-order updates for five stock operations.

```bash
composer require jooservices/wordpress-sdk
```

```php
use JOOservices\WordPressSdk\SiteClient;

$client = new SiteClient('https://example.com');
$page = $client->paginate('wp/v2/posts', ['per_page' => 1])->page();
$posts = $page->items;
```

The package enforces PHP 8.5+ and provides a PHP 8.5/8.6 CI matrix for Composer validation, static analysis, code style, unit coverage, dependency audit and an independent Composer consumer smoke test.

See [Application Password metadata](docs/application-passwords.md), [read-only users](docs/users.md), [search](docs/search.md), [site settings](docs/settings.md), [Site Health](docs/site-health.md), [plugin reads](docs/plugins.md), [theme reads](docs/themes.md), [block-theme global styles](docs/theme-styles.md), [block-theme templates](docs/templates.md), [Block Editor URL details](docs/url-details.md), [font collections](docs/font-collections.md), [font-family CRUD](docs/font-families.md), [font-face resources](docs/font-faces.md), [icon REST resources](docs/icons.md), [block-theme navigations](docs/navigation.md), [block types](docs/block-types.md), [widget types](docs/widget-types.md), [widget CRUD](docs/widgets.md), [sidebars](docs/sidebars.md), [block patterns and directories](docs/block-discovery.md), [block renderer](docs/block-renderer.md), [oEmbed](docs/oembed.md), [Abilities](docs/abilities.md), [synced blocks](docs/synced-blocks.md), [synced-block history](docs/synced-block-history.md), [definitions](docs/definitions.md), [custom taxonomy terms](docs/custom-taxonomies.md), [categories](docs/categories.md), [pattern categories](docs/pattern-categories.md), [tags](docs/tags.md), [classic menus](docs/menus.md), [classic menu items](docs/menu-items.md), [menu locations](docs/menu-locations.md), [comments](docs/comments.md), [media attachments](docs/media.md), [typed posts and pages](docs/content-resources.md), [custom types and history](docs/custom-types-history.md), [REST operation contracts](docs/rest-contracts.md), [HTTP configuration and safety](docs/site-http.md), [authentication](docs/authentication.md), [discovery](docs/discovery.md), [response and pagination](docs/response-pagination.md) and [contributing guidance](docs/contributing.md) for development commands.

The [delivery plan](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24805448/SDK+Delivery+Plan+and+Decisions) tracks the planned phases. The documentation here describes implemented behavior unless explicitly marked as planned.

`make smoke` provisions WordPress 7.1.5 on `127.0.0.1`, seeds users and roles, checks that fixture over HTTP, installs this package in a temporary Composer project, and removes the containers, volumes and generated secrets. `make fixture-up`, `make fixture-test` and `make fixture-down` run those steps separately. `WP_FIXTURE_VERSION` selects `7.1.5`, `7.0.9` or `6.9.12`. The independent Composer consumer calls WordPress through the SDK and verifies authentication, typed posts/pages/custom type and history operations, permission errors and formatted-content round-trip through direct REST and public HTML checks. See [docs/testing.md](docs/testing.md).

The approved release scope and compatibility policy are recorded in [ADR 0001](docs/decisions/0001-compatibility.md). Run `make smoke` for a disposable WordPress site and an independent Composer consumer that exercises SDK auth/read/write/format/cleanup. CI runs this smoke and the versioned inventory matrix.
The shared Client, DTO and Exceptions package boundaries are recorded in [ADR 0002](docs/decisions/0002-shared-package-boundaries.md).

The [external API inventory and release gate](docs/api-audit.md) records every externally callable operation supplied by stock WordPress across the three supported releases (REST route/method pairs, XML-RPC methods, built-in Abilities and core AJAX actions), with reproducible source and disposable-fixture evidence. `make inventory-check` keeps it coherent.
