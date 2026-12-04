# WordPress-supplied external API audit

Related issue: [JOOWP-41](https://jooservices.atlassian.net/browse/JOOWP-41). This is an inventory of stock WordPress on a disposable single-site installation. It is **not** a claim that the SDK implements every operation.

## Evidence and boundaries

The compatibility policy covers the latest stable WordPress feature branch and two predecessors. On 2026-12-04, the [official release archive](https://wordpress.org/download/releases/) lists 7.1.5, 7.0.9 and 6.9.12 as their latest maintenance releases. The two earlier fixtures are built from official archives with SHA-256 verification; all three run on loopback with no plugins.

For each release, `resources/wordpress/` contains:

| File suffix | Source of evidence | Meaning |
| --- | --- | --- |
| `-rest.json` | REST API root served by the running site | Advertised route and HTTP method pairs, including Abilities REST endpoints. |
| `-rest-contract.json` | REST index plus authenticated `OPTIONS` for every route | Endpoint arguments, response schemas and 49-family classification; see [REST contracts](rest-contracts.md). |
| `-xmlrpc.json` | Live `system.listMethods` response | XML-RPC methods advertised by that site. |
| `-abilities.json` | Authenticated Abilities REST listing | Core Ability names exposed to an administrator through REST. |
| `-core-source.json` | Registered callbacks reflected inside the matching official WordPress archive | Core source file and line for REST callbacks, XML-RPC callbacks and Ability registration. |

`tools/check-operation-ledger` proves that every advertised REST pair, XML-RPC method and Ability name has a source reference, and that `operation-ledger.csv` is the exact union across the three releases. Each row has a deterministic `owner_phase`: JOOWP-3 for WordPress REST and XML-RPC, JOOWP-4 for built-in Abilities names and their REST surface. A new or changed route inherits an owner only after its protocol/namespace is classified; the checker rejects ledger drift. Phase ownership is a delivery pointer, not evidence of implemented behavior. `tools/check-core-source-map` reruns reflection in the live fixture and fails on source drift. The source location is the callback entry point, not proof that all behavior is implemented in the SDK.

| WordPress | REST route/method pairs | XML-RPC advertised | Core Abilities REST-exposed | Core source references |
| --- | ---: | ---: | ---: | ---: |
| 7.1.5 | 257 | 79 | 3 | 257 REST, 80 XML-RPC, 3 Abilities |
| 7.0.9 | 253 | 80 | 2 | 253 REST, 80 XML-RPC, 3 Abilities |
| 6.9.12 | 251 | 80 | 2 | 251 REST, 80 XML-RPC, 3 Abilities |

The cross-version ledger has **341 identities**: 258 REST route/method pairs, 80 XML-RPC methods and three core Abilities. `registered_versions` means a core callback or Ability exists in the installed WordPress source. `advertised_versions` means it appeared through that fixture's external discovery endpoint. These columns differ for two entries:

- `pingback.ping` is registered in 7.1.5 but absent from `system.listMethods` on this **local-environment fixture**. This does not establish that WordPress 7.1.5 disables it on every site. The [WordPress core change](https://core.trac.wordpress.org/changeset/62233) describes environment-based pingback filtering.
- `core/get-user-info` is registered in all three source releases but REST-exposed only on 7.1.5 in these fixtures. [WordPress 7.1 Abilities notes](https://make.wordpress.org/core/2026/07/31/abilities-api-improvements-in-wordpress-7-1/) describe its REST exposure.

## Release gap

Four posts/pages item GET/DELETE identities are `implemented`; 31 CRUD/history/media identities are `partial`, and 306 identities are `unmapped`. The twelve history identities cover post/page revision and autosave reads plus autosave creation. Revision DELETE is `partial`: stock WordPress denies it with 403, while the test-only custom-type capability policy proves the SDK success path. Each `partial` row has a public typed contract and representative test references; its complete argument space, permission boundaries, errors and version behavior are not yet proved. Media's nine identities now include binary and multipart upload, metadata, association, reads, item writes, image actions and force deletion on the local WordPress fixture. URL sideloading is modeled for WordPress 7.1+ but has no successful live-site test yet. `partial` is explicitly an open release state, even when its representative scenarios pass. A generic `SiteClient::request()` method and a green inventory comparison do not satisfy an operation contract. Future work must complete every argument/operation and classify an operation unavailable when an installation does not advertise it. Plugin-owned APIs, multisite-only routes, site-specific custom content types and third-party Abilities are dynamic; this stock-site inventory is not evidence of their exhaustive behavior. The SDK must discover them at runtime and test any supported adapter against an appropriate fixture.

To refresh a fixture, start its disposable WordPress site, run `tools/export-fixture-inventory` and `tools/export-core-source-map`, then run `tools/check-operation-ledger --write`. Review the resulting diff and run `make verify`. CI also checks the live source map on every PHP/WordPress matrix job.

For a separate multisite inventory check, run `tools/build-wordpress-fixture VERSION` followed by `tools/audit-multisite VERSION` for each reviewed version (7.1.5, 7.0.9 and 6.9.12). The audit creates a disposable subdirectory network and a secondary site on loopback, compares the primary site's REST route/method, XML-RPC method and authenticated Ability inventories with the stock snapshot, compares both pretty and plain REST indexes on the secondary site, and tears down containers, volumes and credentials. CI runs this audit in each PHP 8.5/pretty-permalink compatibility cell using the built PHP test image. The 2026-12-04 runs found no added, removed or changed route/method or advertised Ability identity in this configuration: 7.1.5 had 133 REST routes, 257 pairs, 79 XML-RPC methods and 3 Abilities; 7.0.9 had 129/253/80/2; 6.9.12 had 127/251/80/2. This checks discovery identity only. Permissions, arguments and responses can still differ on multisite or under other configuration, so the full behavior gate remains open.
