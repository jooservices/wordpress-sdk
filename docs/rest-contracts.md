# WordPress Core REST operation contracts (JOOWP-14)

The reviewed files `resources/wordpress/{version}-rest-contract.json` capture the REST index and authenticated OPTIONS metadata from a disposable, plugin-free WordPress site. They cover the latest stable feature release and two preceding releases in [ADR 0001](decisions/0001-compatibility.md): 7.1.5, 7.0.9 and 6.9.12. This is an **advertised API contract**, not proof that the SDK has implemented an operation. The [external API inventory](api-audit.md) separately records XML-RPC, Abilities and AJAX identities; their behavior belongs to other tickets.

Each route stores its namespace, advertised HTTP methods, per-endpoint method/argument schemas, response schema when WordPress declares one, a representative concrete path and an ID from the [49-family inventory](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24739897/SDK+API+Inventory+and+Compatibility). The four root/index routes use ID 0. `resources/wordpress/rest-families.json` is the machine-readable family map and records the canonical Confluence page. All 49 IDs and names were compared with the current page before this manifest was adopted. A family with zero stock routes remains in the map because a configured site or later version may expose it.

| WordPress | Routes | Route/method pairs | Routes with declared response schema |
| --- | ---: | ---: | ---: |
| 7.1.5 | 133 | 257 | 112 |
| 7.0.9 | 129 | 253 | 108 |
| 6.9.12 | 127 | 251 | 106 |

`tools/export-rest-contract.py` checks the running WordPress version through XML-RPC before exporting, requests every route's authenticated OPTIONS document and compares namespace, methods and endpoints with the index. Parameterized routes use a representative path verified against the route pattern. Site origin and REST root are replaced by `{SITE_ORIGIN}` and `{REST_ROOT}`; output is atomically replaced only after a complete export. The fixture is loopback-only and the HTTP client does not follow redirects. WordPress may encode an empty OPTIONS `args` value as `[]`; the validator accepts both this and object-shaped argument maps.

`tools/check-rest-contract` checks every reviewed contract against the JOOWP-41 live Core route inventory: exact route and method sets, endpoint argument shape/methods, sample path, response-schema count, family counts and version. It rejects local origin/fixture credential traces. The test suite deliberately changes a route method, family and post-title schema and confirms that validation or candidate comparison fails. `make inventory-fixture VERSION=7.1.5` (and the other two versions) rebuilds the runtime snapshots, including OPTIONS contracts. The CI inventory job then fails if any generated snapshot differs from the reviewed files, so route/schema drift requires a deliberate review and new commit.

For one local comparison without modifying reviewed snapshots, use a unique disposable fixture and candidate file:

```bash
export WP_TEST_ENV_FILE=/tmp/joowp14-contract.env
export WP_TEST_PROJECT=joowp14-contract-local
export WP_TEST_PORT=18490
tools/test-wordpress up 7.1.5
tools/export-rest-contract /tmp/joowp14-contract-candidate.json
python3 tools/check-rest-contract --compare 7.1.5 /tmp/joowp14-contract-candidate.json
tools/test-wordpress down
```

The commands above create and remove a local test site. Use a free loopback port and a unique project name; tear down the fixture if an earlier command fails. The actual JOOWP-14 verification re-exported all 133 routes and 112 schemas from a fresh 7.1.5 fixture and matched the reviewed snapshot, then removed its containers/volumes.

The [release gate](decisions/0001-compatibility.md) is stricter: every built-in route/method must eventually map to a documented SDK operation, passing behavior and permission/error tests, and independent live WordPress evidence. The manifest and its green CI drift gate are necessary inputs but do not grant operation-completion credit. Version/site absence is recorded rather than simulated as success. Dynamic plugin/theme routes are discovered per site and need separate adapters or generic extension contracts.
