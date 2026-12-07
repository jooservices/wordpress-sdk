# WordPress-supplied external API inventory and release gate

Related issue: [JOOWP-41](https://jooservices.atlassian.net/browse/JOOWP-41). This is the
versioned inventory of every externally callable operation supplied by **stock WordPress**,
plus the machine checks that keep it finite and coherent. It is the release gate for the
SDK's WordPress-supplied API: a first release is blocked until every operation listed here
has a reviewed SDK contract and live behavior evidence. It is **not** a claim that the SDK
implements any of these operations today, and it is not produced from a single site or a
generic HTTP helper.

## Supported versions and evidence

The compatibility policy (ADR 0001) covers the latest stable feature release and the two
preceding feature releases. On 2026-12-04 the [official release archive](https://wordpress.org/download/releases/)
lists **7.1.5, 7.0.9 and 6.9.12**. Each archive was downloaded from `wordpress.org`, its
published md5/sha1 and computed sha256 recorded in `resources/wordpress/versions.json`, and
the checksums verified before any surface was extracted.

Every version is audited from two independent, reproducible sources:

1. **Static source inventory** (`tools/export-core-source-inventory`) — parses the extracted
   official archive and records, with file:line, every XML-RPC method, core AJAX action,
   built-in Ability and core capability that stock WordPress registers.
2. **Live fixture inventory** (`tools/test-wordpress` + `tools/export-live-inventory` +
   `tools/export-core-source-map`) — builds a version-pinned, no-plugin disposable WordPress
   image, and records the surface it advertises over HTTP plus the reflected source location
   of every registered callback, proving each callback lives under `wp-includes` (bundled
   core) rather than a plugin.

| File suffix (per version) | Source of evidence | Meaning |
| --- | --- | --- |
| `-source.json` | Official source, static extraction | XML-RPC methods, core AJAX actions, Abilities and capabilities, with `wp-includes`/`wp-admin` file:line references. |
| `-rest.json` | Live fixture, unauthenticated REST index (`?rest_route=/`) | Advertised route/HTTP-method pairs, including the Abilities REST surface. |
| `-xmlrpc.json` | Live fixture, `system.listMethods` | XML-RPC methods advertised by that site. |
| `-abilities.json` | Live fixture, authenticated Abilities listing | Ability names REST-exposed to an administrator. |
| `-core-source.json` | Live fixture, `wp eval-file` reflection | Source location of every registered REST, XML-RPC and Ability callback. |

## Result

`tools/check-operation-ledger` builds `resources/wordpress/operation-ledger.csv`, the exact
union of the three releases, and `tools/check-inventory` fails on any drift between the
ledger and the snapshots.

| WordPress | REST routes | REST route/method pairs | XML-RPC advertised | Core Abilities REST-exposed | Core AJAX actions |
| --- | ---: | ---: | ---: | ---: | ---: |
| 7.1.5 | 133 | 257 | 79 | 3 | 98 |
| 7.0.9 | 129 | 253 | 80 | 2 | 98 |
| 6.9.12 | 127 | 251 | 80 | 2 | 98 |

The cross-version ledger has **439 identities**: 258 REST route/method pairs, 80 XML-RPC
methods, 3 built-in Abilities and 98 core AJAX actions. XML-RPC registered in source is 80
for every release; the 7.1.5 fixture advertises 79. `registered_versions` means the callback
is present in that release's source; `advertised_versions` means it appeared through that
fixture's external discovery endpoint. Two entries differ between these columns:

- `pingback.ping` is registered in all three releases but is absent from `system.listMethods`
  on this **local-environment 7.1.5 fixture**. This does not establish that WordPress 7.1.5
  disables it everywhere; it is recorded as an environment-gated availability, not removed.
- `core/get-user-info` is registered in all three releases but is REST-exposed only on 7.1.5
  in these fixtures.

## Classification boundaries

The ledger enumerates **core** operations only. The boundary between what stock WordPress
supplies and what a site adds is recorded per surface in `resources/wordpress/core-surfaces.json`:

- **Core API surfaces** are fully enumerated: REST route/method pairs, XML-RPC methods,
  built-in Abilities, and the 98 stock AJAX actions in `admin-ajax.php`.
- **Dynamic extension hooks** expose *no* static stock action of their own; they are open
  entry points where plugins and themes register operations. `admin-post.php`
  (`admin_post_{action}` / `admin_post_nopriv_{action}`), `async-upload.php`, and the
  `xmlrpc_methods` filter fall here. Core AJAX actions themselves are core; any other
  `wp_ajax_{action}` is plugin or theme owned.
- **Plugin-owned** routes, XML-RPC methods, AJAX actions, custom post types and third-party
  Abilities are provider owned and are not part of the stock inventory. The SDK may discover
  installed extension surface dynamically; typed adapters need a separate ticket.
- **Unavailable / disabled / forbidden** operations are recorded, not invented:
  `wp-mail.php` (post by email) is disabled unless explicitly enabled and configured,
  multisite-only endpoints (`wp-signup.php`, `wp-activate.php`) are absent on a single site,
  and `pingback.ping` is not advertised on the local 7.1.5 fixture.

A green inventory comparison is not operation coverage. The separate `operation-coverage.json`
links implementation tickets to individual operations, contracts and runnable evidence. Rows stay
`unmapped` until their owning ticket supplies a PHP contract, permission/error scenarios and
independent live evidence. The current ledger classifies 223 of 439 identities as
`implemented` and 216 as `unmapped`; JOOWP-192 supplies Block Editor URL details,
JOOWP-191 supplies five block-template-part
write methods, JOOWP-190 supplies five block-template
write methods, JOOWP-189 supplies two block-template
fallback lookups, JOOWP-188 supplies four template and template-part reads,
and JOOWP-187 supplies two global styles reads. JOOWP-28 supplies nine Abilities REST
identities, JOOWP-171 supplies two Font Collections REST identities,
JOOWP-173 supplies seven Navigation CRUD identities, and JOOWP-174 verifies
the 14 existing posts/pages CRUD identities. JOOWP-175 verifies ten stock
posts/pages revision and autosave read/create identities. JOOWP-177 adds seven
stock Site Health REST diagnostic reads. JOOWP-178 adds four widget-type
discovery/encode/render operations. JOOWP-180 adds seven widget CRUD identities,
JOOWP-181 adds five sidebar read/write identities, and JOOWP-182 adds six
version-specific icon reads. JOOWP-183 adds five font-family CRUD identities; advertised PUT/PATCH remain unmapped under JOOWP-184 because the stock 7.1.5 handler rejects the documented payload. Stock revision DELETE
remains unmapped because the current fixture's administrator is denied by WordPress.
JOOWP-185 verifies all seven stock pattern-category REST identities through the existing typed taxonomy client. JOOWP-186 adds four stock font-face REST identities, including URL and file-upload creation.
The ledger itself is the authoritative per-operation status and
owner record.

## Reproducible commands

Refresh the static source inventory (offline, needs the archives or network once):

```bash
tools/fetch-wordpress            # downloads and verifies the three archives (see versions.json)
tools/export-core-source-inventory <wordpress-7.1.5-dir> 7.1.5 resources/wordpress/7.1.5-source.json
# ... repeat for 7.0.9 and 6.9.12
```

Refresh a live fixture inventory (needs Docker and network):

```bash
tools/test-wordpress up 7.1.5         # build the pinned image, start a no-plugin site
tools/export-live-inventory 7.1.5     # write {version}-rest/xmlrpc/abilities.json
tools/export-core-source-map          # write {version}-core-source.json via wp eval-file
tools/test-wordpress down
make inventory-fixture VERSION=7.0.9  # the above, combined, for one version
```

Regenerate and verify the ledger and machine checks:

```bash
python3 tools/check-operation-ledger --write   # regenerate operation-ledger.csv from snapshots
python3 tools/check-operation-ledger           # verify it matches the snapshots
python3 tools/check-inventory                  # schema, coherence, classification and trace checks
make inventory-check                           # same, wired into make precheck
```

## Coverage and gaps

Covered for every supported release: REST route/method pairs and their callback source,
XML-RPC methods (registered and advertised), built-in Abilities (registered and
REST-exposed), the 98 core AJAX actions with their privileged/nopriv and method shape, and
the core capabilities that gate them.

Open follow-ups, deliberately outside JOOWP-41:

- **Per-operation contracts, permission and error scenarios, and live behavior evidence**
  belong to implementation tickets. JOOWP-17 covers nine media REST rows, JOOWP-18 covers seven comments REST rows, JOOWP-122 covers seven category REST rows, and JOOWP-120 covers seven tag REST rows; remaining rows are `unmapped`.
- **AJAX transport, nonce and authentication design** is owned by
  [JOOWP-110](https://jooservices.atlassian.net/browse/JOOWP-110).
- **Multisite** REST route differences and **plugin-owned** typed adapters are audited
  separately; this single-site stock inventory is not evidence of their behavior.
- [JOOWP-14](rest-contracts.md) now records REST index and OPTIONS methods, arguments and response schemas for every stock route. These advertised contracts do not establish SDK behavior, permissions or operation completion.

No implementation ticket may mark an operation complete solely because it appears in this
versioned inventory.
