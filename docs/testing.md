# Testing

The test stack uses WordPress PHP 8.5 Apache, MariaDB and WordPress CLI in Docker. It binds to `127.0.0.1:18485` and does not target an external installation. The generated `.env.test` has disposable credentials and is Git ignored. The 7.0.9 and 6.9.12 fixtures use `tools/build-wordpress-fixture` to build from official release archives with verified checksums.

```bash
tools/test-wordpress up
make precheck
make verify
tools/test-wordpress down
```

`make precheck` validates Composer, checks syntax/static types/style and runs unit tests. `make verify` adds dependency audit, PHPUnit unit/integration/smoke tests with per-file line coverage, and a consumer E2E. Integration tests create two drafts, traverse filtered pages against WordPress, validate raw/rendered fields and clean up; they also verify live validation, missing route and anonymous authentication failures. The E2E copies the package through a Composer path repository into a temporary PHP project, creates a Gutenberg-formatted draft via SDK, reads and lists it through the SDK paginator, reads it independently through WordPress REST, compares raw and rendered content, then deletes the draft. It verifies stored API content; a browser-rendered page assertion is still planned.

The coverage gate currently enforces 100% lines for every production file. It does not yet measure branches. A green foundation suite does not imply the planned resource families are implemented.

The default application-password transport has redirects disabled. Unit tests verify that HTML and scalar bodies on 401/403 still map to their permission categories without echoing the body. The Docker readiness checks bound each HTTP request to five seconds.

Discovery unit tests cover index parsing, malformed data, registered versus allowed methods, permission and absence statuses, and server failures. Live integration tests compare an authenticated application-password identity with an anonymous identity. On the disposable WordPress fixture, `OPTIONS` for a missing route returns HTTP 200 and an empty JSON array; a regression test verifies the SDK classifies it as unavailable.

The [compatibility decision](decisions/0001-compatibility.md) covers the latest stable WordPress feature release and two predecessors. CI runs validation, lint, audit, API inventory comparison and independent Composer consumer E2E on PHP 8.5 and 8.6, against each of WordPress 7.1.5, 7.0.9 and 6.9.12. PHP 8.5 runs unit, integration and smoke tests with per-file line coverage. PHP 8.6 runs the same three suites without coverage because PCOV 1.0.12 does not compile against PHP 8.6. The WordPress containers run PHP 8.5; the PHP matrix varies the SDK consumer runtime. A separate security job runs Gitleaks, Semgrep PHP SAST and pull-request dependency review. Workflow audit runs actionlint and Zizmor; CodeQL analyzes GitHub Actions workflows. PHP source security analysis belongs to Semgrep because CodeQL does not support PHP. `SDK quality gate` passes only when security, workflow audit, CodeQL and all six compatibility combinations pass. The protected `develop` branch requires that gate, the PR guard and resolved review conversations.

The complete SDK release also requires a generated operation-level inventory for every WordPress-supplied external API. Each advertised REST method, Abilities operation and XML-RPC method must map to a public SDK contract and passing success, permission, error and independent live-site scenarios. Current tests verify only the foundation, so this gate is open.

To reproduce REST and XML-RPC inventory snapshots from the disposable stock fixture, run `tools/export-fixture-inventory` after `tools/test-wordpress up`. The wrapper reads the running WordPress version and uses it for the manifest names and version fields. The REST exporter uses the SDK's REST-root discovery API, supports pretty and plain permalinks; the XML-RPC exporter calls `system.listMethods`. Both accept loopback sites only. The JSON files are observed inventories, not claims that their operations are implemented or passing. `resources/wordpress/operation-ledger.csv` is the union of 258 REST route/method, 80 XML-RPC method and 3 core Ability identities across the three current fixtures. Every row is currently `unmapped`: the generic REST transport is not evidence of a dedicated SDK contract or per-operation behavior. `tools/check-operation-ledger` verifies that the ledger matches runtime snapshots and core callback source maps, and `--write` refreshes rows while preserving reviewed contract and test columns. `tools/check-core-source-map` checks live callback source drift. An `implemented` row must name the SDK contract and success, permission, error and live-site evidence. The release gate remains open until every applicable row has that evidence or a justified `unavailable` classification. Authenticated REST listings enumerate three REST-exposed core Abilities on 7.1.5 and two on each predecessor. Registered plugin Abilities remain dynamic and outside the stock fixture.

See [API audit](api-audit.md) for registered versus advertised version behavior and remaining scope.
