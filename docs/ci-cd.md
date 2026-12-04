# CI/CD and merge gate

The SDK is a public PHP 8.5+ Composer package. [PR #1](https://github.com/jooservices/wordpress-sdk/pull/1) remains open at the owner's request. Passing CI does not authorize merge or release.

## Pull request pipeline

| Gate | Checks | Failure behavior |
| --- | --- | --- |
| PR guard | Ticket, PR template and commit identity | Blocks the required PR guard check. |
| Security scans | Gitleaks on current tracked/untracked source and Git history, Semgrep PHP SAST, Dependency Review on PR | Any finding or scanner failure fails the job. Composer audit also runs in every PHP/WordPress matrix job. |
| Workflow audit | actionlint v1.7.12 and Zizmor v1.30.1 | Invalid workflow syntax or a failing workflow security audit fails the job. |
| CodeQL GitHub Actions | CodeQL analyzes Actions workflow code | Analysis failure fails the job. CodeQL does not analyze PHP; Semgrep owns PHP SAST. |
| Compatibility | PHP 8.5 and 8.6 × WordPress 7.1.5, 7.0.9 and 6.9.12 | Any combination fails the matrix job. `fail-fast: false` preserves evidence from all combinations. |
| SDK quality gate | Requires success from security, workflow audit, CodeQL and the complete compatibility matrix | A failed, cancelled or skipped dependency fails the aggregate check. |

Each compatibility job builds its own PHP consumer image, installs locked Composer dependencies and starts stock WordPress plus MariaDB in disposable Docker containers. The two earlier WordPress branches are built from checksum-verified official archives using `tools/build-wordpress-fixture`; setup checks the running WordPress version against the matrix value. It runs Composer validation, PHP syntax, Pint, PHPCS, PHPStan, PHPMD and PHP-CS-Fixer lint, dependency audit, unit/integration/smoke tests, Python REST contract exporter regression tests, exact REST and XML-RPC inventory comparison, and an independent Composer consumer E2E. The E2E writes a formatted draft through the installed SDK, lists it through the SDK paginator, verifies stored raw/rendered content with a separate REST client, exercises typed posts/pages templates and a custom post type with revision/autosave history, then cleans up. A browser formatting assertion is still open under JOOWP-37. Exact REST, XML-RPC and exposed Abilities inventory equality, authenticated `OPTIONS` contract comparison, live core callback source comparison and `tools/check-operation-ledger` detect API drift; they do not prove every operation has an SDK contract. In the three PHP 8.5/pretty-permalink cells, `tools/audit-multisite` also creates a separate disposable network and subsite, then compares their advertised REST route/method, XML-RPC and Abilities identities against the reviewed stock snapshots. This guards multisite inventory drift but does not prove multisite permission or response behavior. The ledger currently has 4 `implemented`, 31 `partial` and 306 `unmapped` identities, including twelve posts/pages history rows with partial evidence. The per-operation behavior gate remains open.

PHP 8.5 uses PCOV to enforce 100% line coverage for every production file; this exceeds the owner's 85% minimum. PHP 8.6 runs the same functional suites without coverage because PCOV 1.0.12 does not compile against PHP 8.6. PHP-CS-Fixer 3.95.33 only supports PHP syntax through 8.5 and refuses to run on 8.6; all PHP 8.5 cells run the complete lint suite, while PHP 8.6 cells run syntax, Pint, PHPCS, PHPStan and PHPMD through `make lint-compat`. This keeps every supported checker active without enabling PHP-CS-Fixer's unsupported-runtime mode. Branch coverage remains an open release gate. The WordPress server images use PHP 8.5 in all eight combinations, so the matrix changes only the external SDK consumer runtime.

## Local reproduction

```bash
tools/test-wordpress up
make precheck
make verify
tools/test-wordpress down
```

`make verify` runs the local security, workflow, coverage, inventory and consumer gates. CI uses its own job boundaries so the PHP consumer containers do not need to run Docker scanners from inside a container. CI accepts `workflow_dispatch` for a manually selected branch when a pull-request synchronization event is delayed. PR guard also accepts manual dispatch with `pr_number`; it fetches that open PR and requires its head SHA to equal the selected branch SHA and its base to be `develop` before running the same guard against the fetched PR and commit range. A run for another head cannot satisfy the current PR. PR guard concurrency is keyed by head SHA so a delayed event from an older commit cannot cancel the current-head check. Normal pull-request triggers remain the default. To test a specific WordPress release, set `WP_TEST_ENV_FILE`, `WP_TEST_PORT`, `WP_TEST_PROJECT` and `WP_TEST_WORDPRESS_IMAGE` when starting its fixture, then pass `WP_TEST_ENV_FILE` to the test command. A fixture records its project name in its ignored environment file; `up` refuses a project mismatch before reusing its application password. Legacy fixture files without this marker must be stopped and recreated. See `tools/test-wordpress` and [testing.md](testing.md).

## Branch and release controls

`develop` requires a PR, successful `SDK quality gate` and `Template, ticket and identity` checks, and resolution of review conversations. Admins are subject to the same rule. The repository Dependency Graph and vulnerability alerts are enabled for Dependency Review. PR review feedback must be resolved or answered in its thread; CI success alone does not settle a review.

There is no tag-driven release workflow yet. JOOWP-40 owns final release evidence; publishing, tagging and merging need a separate owner decision after the SDK's API and behavioral coverage are complete. The current public package includes typed content, history and media scenarios on top of the REST foundation, but does not yet implement every WordPress-supplied operation.
