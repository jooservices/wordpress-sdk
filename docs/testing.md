# Disposable WordPress smoke

The SDK runs outside WordPress. This fixture is a disposable site for integration and smoke checks. It binds loopback only and rejects every other host.

`make smoke` is the one-command lifecycle:

1. Create a unique Compose project whose name starts with `joowp13-`.
2. Start MariaDB and the selected WordPress image. The site port is published on `127.0.0.1` only. The database port is not published.
3. Install WordPress with WP-CLI and seed a fixed roster.
4. Run fixture HTTP checks and an independent Composer consumer.
5. Remove that project's containers, volumes and network, then delete the generated env file.

`make fixture-up`, `make fixture-test` and `make fixture-down` are the same steps separately. `up` and `down` use the ignored `.env.test` file unless `WP_FIXTURE_ENV_FILE` points somewhere else. `smoke` always uses a private temporary env file, so it does not touch a site you already started.

## Versions

[ADR 0001](decisions/0001-compatibility.md) supports the latest stable WordPress feature release and the two preceding feature releases. The fixture versions are the newest maintenance release of each branch recorded there:

| Version | Image | Default |
| --- | --- | --- |
| 7.1.5 | `wordpress:7.1.5-php8.5-apache` | yes |
| 7.0.9 | `joowp13-wordpress:7.0.9-php8.5` | |
| 6.9.12 | `joowp13-wordpress:6.9.12-php8.5` | |

`7.0.9` and `6.9.12` are built from the wordpress.org tarball onto `wordpress:php8.5-apache`. The build checks the pinned sha256 and the sha1 wordpress.org publishes. Select one with `WP_FIXTURE_VERSION`. The WordPress container PHP is the fixture runtime. The package consumer remains PHP 8.5 or newer. CI runs package checks on PHP 8.5 and 8.6, and independent installed-SDK smoke jobs on all three WordPress versions.

## Seeded roster

| Login | Role |
| --- | --- |
| `joowp13_admin` | `administrator` |
| `joowp13_editor` | `editor` |
| `joowp13_author` | `author` |
| `joowp13_subscriber` | `subscriber` |
| `joowp13_reviewer` | `joowp13_reviewer` (`read`) |

Passwords and application passwords are generated into the env file with mode `0600`. The commands do not print them. The package-consumer process is started without those variables.

## What a successful smoke proves

- The running WordPress version matches the requested maintenance release.
- The seeded users and roles match the roster above.
- Anonymous `POST /wp-json/wp/v2/posts` returns 401.
- The administrator application password can read `/wp-json/wp/v2/users/me` and create a published post.
- A public read of that post returns 200.
- The subscriber application password receives 403 for the same write.
- Deleting the post makes the public read return 404.
- The installed Composer consumer verifies seven comment REST operations, all 20 advertised collection filters and 13 advertised create arguments against independent REST, public formatted rendering, parent replies, POST/PUT/PATCH, Trash and force deletion, plus anonymous/subscriber, missing and invalid cases.
- A temporary Composer project installs `jooservices/wordpress-sdk` from this checkout and uses `SiteClient` with `ApplicationPassword` to authenticate, create two draft posts (one with formatted blocks), read stored and rendered formatting through `ApiResponse`/`RawRenderedField`, traverse exactly two filtered pages through `Paginator`, verify route/resource/validation errors and subscriber 403 plus missing/invalid credentials 401, then delete both drafts. It also exercises typed posts/pages create, edit-context raw read, filtered page/list, publish, POST/PUT/PATCH, Trash and force delete, typed permission/validation failures, direct independent REST reads and published public HTML formatting.
- Cleanup leaves no container, volume or network for that Compose project.

The fixture-level HTTP checks use direct requests to prove that WordPress and its seeded roles are ready. The independent Composer consumer then uses only the installed SDK package for authenticated read/write, permission failures and formatted-content round-trip. Credentials are copied into a private temporary file mounted for the consumer, not passed as command arguments or inherited environment variables. A green `make smoke` reports `sdk-http=ok`, `sdk-auth=ok` and `sdk-discovery=ok` only after both layers pass; the consumer output also confirms response, pagination and error behavior.

## Isolation

- Project names must match `joowp13` with optional lowercase suffixes. Names containing `joowp-sdk` are rejected, so this tool does not select the existing `joowp-sdk-*` projects.
- The only accepted site host is `127.0.0.1`. Other addresses, including LAN addresses, are rejected and are not echoed.
- Automatic ports come from `18620-18719`.
- Two `make smoke` runs use different project names and different env files. Run `make smoke` twice from a clean tree when checking that the lifecycle is repeatable.
- `WP_FIXTURE_EXPECT_VERSION` compares `wp core version` with an expected value. A mismatch exits non-zero and `make smoke` still removes the project.

Set `WP_FIXTURE_PHP_IMAGE` to run Composer and the consumer checker in a PHP 8.5 image, for example `joowp13-php:8.5`. The image name must not be a `joowp-sdk-*` tag. Leave it unset to use PHP 8.5 or newer on the host.

## Verified local smoke runs

On 2026-12-04, `make smoke` passed twice from clean state on WordPress 7.1.5: once with native PHP 8.5 and once with the PHP 8.5 consumer image. The same Docker consumer passed on WordPress 7.0.9 and 6.9.12. Every run verified SDK auth/read/write, 401/403 permission behavior, block-content formatting and cleanup with no Compose resources left behind. The CI matrix repeats this on fresh runners for each supported WordPress version.

On 2026-12-05, the updated JOOWP-12 consumer passed on a fresh WordPress 7.1.5 disposable site, including two-page filtered pagination, formatted raw/rendered content and route/resource/validation errors. The project containers, volumes and network were removed. CI still needs to run the updated consumer against all three versions.

## REST contract inventory gate

On 2026-12-05, JOOWP-19's read-only users consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. Each installed Composer consumer checked the live GET route/OPTIONS identities, all 15 collection arguments, representative filter behavior, typed and projected user records, pagination, administrator/subscriber/anonymous permissions, missing users and independent cURL REST readback. Every run removed its Compose containers, volumes and network. Local `make verify` passed 162 PHPUnit tests (including three integration tests skipped without a live fixture), 1024 assertions, 36 Python tooling tests and 100% per-file line coverage across 60 source files. The PR's exact-head CI and review gates remain pending.

On 2026-12-05, JOOWP-147's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked the nine user write method identities, typed create/update/delete, all three update aliases on item and current-user routes, role denials, duplicate username handling, independent REST readback and temporary-user cleanup. WordPress returns HTTP 500 with `existing_user_login` for a duplicate username; the SDK maps that specific Core error to validation while keeping the response body private. CodeRabbit found that a failed user write could expose the password in captured PHP exception arguments; the SDK now marks password-bearing parameters sensitive and a unit test verifies all seven write methods with `zend.exception_ignore_args=0`. Local `make verify` passed 169 PHPUnit tests (three live integration tests skipped without a fixture), 1099 assertions, 36 Python tooling tests and 100% per-file line coverage across 62 source files. CI must repeat the final review-fix commit and all three versions.

On 2026-12-05, JOOWP-148's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checks all three Application Password GET method identities for `me` and numeric user IDs, live OPTIONS GET arguments, administrator and subscriber self reads, independent REST readback, unauthorized and forbidden reads, missing UUID behavior, and temporary-container cleanup. The first parallel 6.9.12 attempt could not bind an already allocated localhost port; its sequential retry passed. Local `make verify` passed 175 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1169 assertions, 36 Python tooling tests and 100% per-file line coverage across 65 source files. CI must repeat the final commit before merge.

On 2026-12-05, JOOWP-149's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checks the collection POST OPTIONS arguments, current-user and authorized numeric-user creation, subscriber self creation, one-time password use for a new authenticated SDK client, independent REST metadata readback without the secret, cross-user and anonymous denials, invalid input, and independent credential cleanup. CodeRabbit found that native PHP clone could copy the one-time result even though DTO copying was blocked; the SDK now rejects native clone with a dedicated unit test. The final local `make verify` after that fix passed 182 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1223 assertions, 36 Python tooling tests and 100% per-file line coverage across 66 source files. CI must repeat the final commit and all three WordPress versions.

On 2026-12-05, JOOWP-150's installed Composer consumer passed sequentially on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked the POST/PUT/PATCH update aliases, `me` and numeric-user paths, independent REST GET readback after each rename, unchanged `app_id`, permission and invalid-input errors, secret absence and cleanup. The first 7.1.5 attempt exposed a WordPress Core contract discrepancy: OPTIONS advertises `app_id` on update, but Core's controller omits it and only persists `name`; the SDK now offers name-only updates and documents this. Exact CI-image `make verify` passed 185 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1260 assertions, 36 Python tooling tests and 100% per-file line coverage across 66 source files. CI must repeat the final commit and all three WordPress versions.

On 2026-12-05, JOOWP-151's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It used SDK methods to revoke one credential and all credentials belonging to a temporary user, checked live DELETE OPTIONS, typed previous metadata and bulk count, independent REST readback, denied authentication using revoked secrets, role and invalid-UUID failures, temporary-user removal and Docker cleanup. Local `make verify` passed 188 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1286 assertions, 36 Python tooling tests and 100% per-file line coverage across 68 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-20's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. The Search GET flow checks all eight live OPTIONS arguments, typed result fields, pagination, include/exclude, `_fields` identity, independent REST readback, administrator/subscriber/anonymous access, invalid values and project cleanup. Host `make verify` and the exact PHP 8.5 CI image passed 191 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1312 assertions, 36 Python tooling tests and 100% per-file line coverage across 70 source files. The PHP 8.6 CI image passed precheck, HTTP safety, installed Composer autoload and dependency audit. Exact-head GitHub CI must repeat the final commit before merge.

On 2026-12-05, JOOWP-152's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. Settings GET checks the zero-argument live OPTIONS contract, all 20 core schema fields, independent REST readback, a setting registered by the temporary fixture plugin, anonymous/subscriber denials and Docker cleanup. The first 7.1.5 run showed that WordPress can return `null` for `site_logo` even though its schema declares integer; its settings controller explicitly converts a stored value that fails schema validation to null. The SDK now preserves null values for every typed setting. Local `make verify` passed 194 PHPUnit tests (three fixture-dependent integration tests skipped without a fixture), 1355 assertions, 36 Python tooling tests and 100% per-file line coverage across 72 source files. The PHP 8.6 CI image passed precheck, HTTP safety, installed Composer autoload and dependency audit. Exact-head GitHub CI remains pending.

`make inventory-check` validates the reviewed REST/OPTIONS snapshots, 49-family map and JOOWP-41 core inventory offline. `make inventory-fixture VERSION=<version>` re-exports the live contract on a disposable stock site; CI runs it for all three supported WordPress versions and fails on any changed route, method, endpoint argument or response schema. See [REST contracts](rest-contracts.md).

On 2026-12-05, JOOWP-15 typed posts/pages installed-package smoke passed on a fresh WordPress 7.1.5 fixture with independent REST and public HTML readback. Docker cleanup confirmed all project containers, volumes and network removed. CI still needs to verify this change on the other two supported WordPress versions.

On 2026-12-05, JOOWP-16 extends the installed-package consumer with a fixture plugin that exposes a custom post type under a nondefault REST namespace/base, plus enabled and disabled history routes. The consumer checks typed revision/autosave methods, direct REST readback, raw block formatting, stock revision DELETE denial and cleanup. Local and CI evidence for this ticket must be recorded only after the corresponding run passes.

On 2026-12-05, JOOWP-17's installed Composer consumer passed against stock WordPress 7.1.5, 7.0.9 and 6.9.12. It verifies binary and multipart uploads, metadata and parent association, independent public image bytes and REST metadata, the advertised collection/create/update/edit argument names and variants, POST/PUT/PATCH, post-processing, deletion and negative permission/size/type cases. URL sideload and its follow-up metadata update run only where advertised (7.1.5). All three disposable projects removed their containers, volumes and networks. Local `make verify` passed 122 PHPUnit tests, 635 assertions and 100% per-file line coverage across 38 source files before the operation-ledger classification update; CI must repeat the complete final commit.

On 2026-12-05, JOOWP-18's installed Composer consumer passed against stock WordPress 7.1.5, 7.0.9 and 6.9.12. The comment flow checks the seven route/method identities, 20 collection filters and 13 create arguments, item GET/POST/PUT/PATCH/DELETE, raw and rendered formatting, replies, public read, anonymous/subscriber write denial, missing and invalid responses, Trash and force delete, with independent REST readback and cleanup. An additional 7.1.5 run passed after the final item GET/DELETE OPTIONS argument check. Local `make verify` passed 133 PHPUnit tests, 746 assertions and 100% per-file line coverage across 42 source files, plus 36 Python tool tests. CI must repeat the final commit before merge.

On 2026-12-05, JOOWP-122's installed Composer consumer passed against stock WordPress 7.1.5, 7.0.9 and 6.9.12. The category flow checks the seven route/method identities, all 12 advertised collection filters, five create arguments, item GET/POST/PUT/PATCH/DELETE arguments, parent hierarchy, formatted description persistence, role denial, missing/invalid cases, independent REST readback and cleanup. Local `make verify` passed 140 PHPUnit tests, 816 assertions and 100% per-file line coverage across 46 source files, plus 36 Python tool tests. CI must repeat the final commit before merge.

On 2026-12-05, JOOWP-120's installed Composer consumer passed against stock WordPress 7.1.5, 7.0.9 and 6.9.12. The tag flow checks all seven route/method identities, all 12 advertised collection filters including `offset`, four create arguments, item GET/POST/PUT/PATCH/DELETE arguments, search and nonhierarchical behavior, exact formatted description persistence, role denial, missing/invalid cases, independent REST readback and cleanup. Offset windows have no page-number navigation; the SDK validates the collection and totals while ignoring offset Link relations. Local `make verify` passed 147 PHPUnit tests, 860 assertions and 100% per-file line coverage across 48 source files, plus 36 Python tool tests. CI must repeat the final commit before merge.

On 2026-12-05, JOOWP-153's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked all 20 writable settings against live OPTIONS, POST/PUT/PATCH, plugin-registered settings, independent raw REST readback, invalid values, role and anonymous denials, and original-value restoration in `finally`. WordPress 7.1.5 returned `null` on a separate GET after PATCHing `use_smilies` to false despite returning false in the write response; the SDK preserves both server responses. All three fixtures removed their containers, volumes and network. Local `make verify` passed 198 PHPUnit tests (three fixture-dependent tests skipped), 1376 assertions, 36 Python tooling tests and 100% per-file line coverage across 73 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-154's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It compared typed plugin collection and item reads with live GET OPTIONS and independent raw REST reads, checked context, status and search filters, missing identifiers and administrator/subscriber/anonymous permissions. The three fixtures removed their containers, volumes and network. Local `make verify` passed 201 PHPUnit tests (three fixture-dependent tests skipped), 1454 assertions, 36 Python tooling tests and 100% per-file line coverage across 75 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-155's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked the POST OPTIONS argument contract, invalid and unavailable slugs, subscriber and anonymous denial, installation and activation of the checksum-pinned Classic Editor 1.6.7 WordPress.org package, and independent raw REST readback of the installed version and status. All three fixtures removed their containers, volumes and network. Local `make verify` passed 204 PHPUnit tests (three fixture-dependent tests skipped), 1489 assertions, 36 Python tooling tests and 100% per-file line coverage across 76 source files. Exact-head CI remains pending.

JOOWP-155's review-driven fixture cleanup was verified by running `fixture-test` twice on the same disposable WordPress 7.1.5 site; both installed Composer consumer runs passed and `fixture-down` removed the project resources. The installation test deactivates and deletes its plugin in `finally`, including when readback after installation fails. Local `make verify` remained green after this fix; exact-head CI must confirm it on all three WordPress versions.

On 2026-12-05, JOOWP-156's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked live OPTIONS for the three item update aliases and arguments, set active/inactive status through POST/PUT/PATCH, confirmed each transition with independent raw REST GET, checked invalid status, missing plugin and subscriber/anonymous denials, and restored the fixture plugin's original state in `finally`. All three fixtures removed their containers, volumes and network. Local `make verify` passed 206 PHPUnit tests (three fixture-dependent tests skipped), 1529 assertions, 36 Python tooling tests and 100% per-file line coverage across 77 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-157's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked live collection and item OPTIONS schemas (20 theme fields) and GET arguments, typed list/item records, active-status filtering, sparse item projections, independent raw REST readback, subscriber/anonymous denial and missing-theme errors. Malformed response shapes are covered by unit tests. Each fixture removed its containers, volumes and network. Local `make verify` passed 209 PHPUnit tests (three fixture-dependent tests skipped), 1642 assertions, 36 Python tooling tests and 100% per-file line coverage across 79 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-158's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It reused only the checksum-pinned Classic Editor plugin installed by the preceding fixture, checked live DELETE OPTIONS arguments, verified WordPress refuses active-plugin and lower-role deletion, deactivated it through the SDK, deleted it through the typed SDK method, independently confirmed REST 404, and checked that every preexisting plugin retained its status and version. The install fixture's `finally` still cleans up if a test aborts. All three fixtures removed containers, volumes and networks. Local `make verify` passed 212 PHPUnit tests (three fixture-dependent tests skipped), 1682 assertions, 36 Python tooling tests and 100% per-file line coverage across 80 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-21's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. It checked live OPTIONS contracts for the three block type GET routes and all 33 schema fields, compared typed list/namespace/item results with independent raw REST, and checked namespace filtering, sparse projection, missing block/namespace and lower-role denial. All three fixtures removed their containers, volumes and networks. Local `make precheck` passed 209 unit tests with 1784 assertions, 36 Python tooling tests, PHPStan, PHPCS and inventory contracts. Local `make verify` passed 215 PHPUnit tests (three fixture-dependent tests skipped), 1797 assertions, 36 tooling tests, audit and 100% per-file line coverage across 82 source files. Exact-head CI remains pending.

On 2026-12-05, JOOWP-159's installed Composer consumer passed on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. A disposable must-use fixture registered a formatted local pattern/category and pinned only the two WordPress.org directory upstream responses. The consumer checked all four live OPTIONS schemas and argument lists; independently compared every stock field of the four typed DTOs with raw REST; verified registered and remote pattern markup, empty block search, upstream failure mapping and subscriber/anonymous denial. All three fixtures cleaned up containers, volumes and networks. Local `make precheck` passed 212 unit tests with 1895 assertions, 36 tooling tests, PHPStan, PHPCS and inventory contracts. Local `make verify` passed 218 PHPUnit tests (three fixture-dependent skips), 1908 assertions, audit and 100% per-file line coverage across 90 source files. Exact-head CI remains pending.
