# REST operation contract manifest

Related issue: [JOOWP-14](https://jooservices.atlassian.net/browse/JOOWP-14). The versioned `resources/wordpress/<version>-rest-contract.json` files capture the live REST index and authenticated `OPTIONS` metadata on a disposable stock WordPress site. The source of the 49 resource-family names is [the project API inventory](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24739897/SDK+API+Inventory+and+Compatibility); the machine-readable copy is `resources/wordpress/rest-families.json`.

| WordPress | Routes | Route/method pairs | Routes with response schema | Discovery/index routes |
| --- | ---: | ---: | ---: | ---: |
| 7.1.5 | 133 | 257 | 112 | 4 |
| 7.0.9 | 129 | 253 | 108 | 4 |
| 6.9.12 | 127 | 251 | 106 | 4 |

Each route entry records the namespace, every method, the registered argument schemas for each endpoint, any response schema returned by `OPTIONS`, a representative URL that matches the route pattern, and its resource-family ID. The exporter compares the REST index and `OPTIONS` methods and endpoint arguments for every route and fails if they disagree. It sends `OPTIONS` to every route, including parameterized routes, using a deterministic representative URL. All current routes returned HTTP 200 with endpoint metadata on the stock fixtures; 21 routes in each release have no declared response schema. The four discovery/index routes use family ID `0`; the 49 project families keep IDs 1–49.

The 7.1.5 stock fixture has no routes for family 3 (custom post types), 10 (custom taxonomy terms) or 49 (plugin/theme/custom routes); those require a separate installation that exposes them. Family 43 (view configuration) appears in 7.1.5 but not 7.0.9 or 6.9.12. Family 42 (icons) appears in 7.1.5 and 7.0.9 but not 6.9.12. The manifest records zero for absent families and the SDK must report their absence at runtime. A new, unmapped route causes the exporter to fail until the family classification is reviewed.

Site-origin URLs inside WordPress schemas are replaced by `{SITE_ORIGIN}`, and pretty or plain-permalink REST URLs are replaced by `{REST_ROOT}`. A WordPress 7.0.9 plain-permalink fixture reproduced the same contract snapshot as the pretty-permalink fixture. Credentials and site-specific user data are not written to the manifest. The snapshot comparison runs in all six PHP/WordPress CI combinations and detects additions, removals and changes to methods, argument schemas or response schemas. A deliberate change to the post title response-schema type was rejected by `tools/check-fixture-inventory` during the JOOWP-14 audit.

These files describe what WordPress advertises; they do **not** prove any SDK resource operation works. The 341-row ledger records the posts and pages item GET and DELETE identities as `implemented`, 31 CRUD/history/media identities as `partial`, and 306 identities as `unmapped`. The item GET cases cover the three `context` values, ID in the route, password-protected content, `excerpt_length`, and the global `_fields` projection. The item DELETE cases cover ID in the route, default Trash behavior, `force=true` permanent removal, repeated Trash errors, permissions and missing resources. Independent raw REST checks, consumer E2E and the three-version CI matrix verify these four identities. Twelve posts/pages history rows now have typed calls, success, permission/error and independent live-site evidence; revision DELETE is `partial`: stock WordPress denies it with 403, while the test-only custom-type capability policy proves the SDK success path. The remaining `partial` identities still lack exhaustive argument and version behavior. The 49 families are grouping aids, not a substitute for one-by-one operation coverage. The manifest covers stock single-site WordPress only; custom post types, plugins, themes and multisite require their own runtime discovery and fixtures.

`WordPressCollectionFiltersTest` checks the names of all 27 posts and 22 pages collection GET arguments against each versioned contract. On a disposable site it sends every argument through the typed client and an independent raw REST reader, compares returned IDs, and verifies selected filter results. It also exercises the array and advanced object forms of built-in taxonomy filters. These collection operations remain `partial`: parity on these fixtures does not establish every value, permission, error and interaction of the advertised filters.

`WordPressContentCreateArgumentsTest` checks all 18 posts and 16 pages collection POST argument names against the same three contracts. It creates one isolated resource per argument through `ContentWrite`, then reads the persisted field through independent raw REST. The scenarios include the registered `footnotes` meta field, dates, a tag, the default category and a page parent. The two create operations remain `partial`: the representative values do not yet cover every schema variant, invalid input, capability boundary or cross-field interaction.

`WordPressContentUpdateArgumentsTest` checks all 19 posts and 17 pages item write arguments, including the path ID, for each of `POST`, `PUT` and `PATCH` against all three contracts. For every verb and field it creates an isolated draft, sends the typed write, reads the persisted value through independent raw REST, and cleans up. The cases include a new category, tag and page parent. All six item write identities remain `partial`: accepted no-op values such as `template=''` do not prove non-default mutations, and the matrix does not exhaust schema variants, invalid values, permission boundaries or field interactions.

`WordPressContentAuthorTest` adds non-default author behavior. It creates a temporary Author user on the disposable site, assigns that user on typed post/page creation, and changes an admin-owned post/page to that user with each typed item write verb. Independent REST reads verify the stored author IDs before and after mutation; the content and user are removed afterward.

`WordPressContentFeaturedMediaTest` uploads a real 1×1 PNG through a test-only raw REST fixture, then assigns its nonzero ID through the typed posts/pages clients on create and each item write verb. Independent REST reads verify the persisted image ID and subsequent reset to zero; the test removes all content and the attachment. This verifies the content field, not an SDK media-upload contract. Exhaustive variants, errors, permissions and interactions remain open, so the create and update identities remain `partial`.

`WordPressMediaCreateArgumentsTest` compares media collection POST argument names advertised by the running WordPress version with representative SDK upload scenarios. It sends each accepted argument separately, reads the stored attachment through an independent REST client, and removes it. On stock 7.1.5, `status=draft` is normalized to `inherit`; `convert_format` and `generate_sub_sizes` are accepted request controls rather than response fields. The advertised `featured_media` argument returns `rest_no_featured_media` for a stock attachment, even after WordPress has created the asset; the test locates and deletes that orphan. WordPress 7.1 URL sideload has a typed SDK method but no successful live fixture yet. This is argument-name and representative behavior evidence, not exhaustive value, permission or cross-field coverage, so the route remains `partial`.

`WordPressContentTemplateTest` uses a test-only must-use plugin on the disposable site to register one non-default template for both built-in post types. Typed creation and item POST/PUT/PATCH assign that slug, independent REST reads verify the stored value, public HTML confirms WordPress selected the template, and subsequent writes restore the default. Unregistered slugs are rejected. The plugin exposes no new REST route, and the stock route inventory remains unchanged. This proves a registered non-default template value works; it does not exhaust theme-specific template choices, invalid/permission variants or cross-field interactions, so the corresponding operation rows remain `partial`.

To regenerate the current fixture:

```bash
fixture_dir="$(mktemp -d /tmp/joowp-contract-715.XXXXXX)"
WP_TEST_ENV_FILE="$fixture_dir/.env.test" WP_TEST_PROJECT=joowp-sdk-contract-715 \
  WP_TEST_PORT=18486 WP_TEST_WORDPRESS_IMAGE=wordpress:7.1.5-php8.5-apache \
  WP_TEST_EXPECT_VERSION=7.1.5 tools/test-wordpress up
WP_TEST_ENV_FILE="$fixture_dir/.env.test" tools/export-rest-contract
WP_TEST_ENV_FILE="$fixture_dir/.env.test" make inventory-check operation-ledger-check
WP_TEST_ENV_FILE="$fixture_dir/.env.test" tools/test-wordpress down
rmdir "$fixture_dir"
```

Choose an unused loopback port for the fresh fixture. `tools/export-rest-contract` independently checks the running WordPress version before atomically replacing the snapshot. Use a separate ignored `WP_TEST_ENV_FILE`, port, project and image for the two older WordPress releases as documented in [testing.md](testing.md).
