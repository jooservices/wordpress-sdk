# ADR 0001: SDK release scope and compatibility

Status: accepted for the WordPress-supplied API boundary, version policy and transport meaning; third-party adapter selection remains open. Recorded for [JOOWP-6](https://jooservices.atlassian.net/browse/JOOWP-6) under [JOOWP-1](https://jooservices.atlassian.net/browse/JOOWP-1), 2026-12-04. The [Confluence external API contract](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24871163) owns the detailed operation audit.

## Business boundary

The SDK is a standalone Composer package for PHP applications running **outside** WordPress. It calls externally exposed WordPress APIs over HTTP(S), provides consistent PHP operations and response/error contracts, and does not require the separate JOOservices WordPress Core framework, Laravel, a WordPress runtime or direct database access. A WordPress PHP function or hook that has no remotely callable endpoint cannot be offered as an external SDK operation.

The first release is blocked until **every externally callable operation supplied by stock WordPress** on the supported versions has a reviewed SDK contract and live behavior evidence. A generic HTTP request helper alone does not count as operation coverage. Route and capability discovery must distinguish unavailable, disabled and forbidden operations from implemented ones. This gate currently includes Core REST route/method pairs, XML-RPC methods, built-in Abilities and Core AJAX actions. [JOOWP-41](https://jooservices.atlassian.net/browse/JOOWP-41) must continue auditing other externally callable Core surfaces; this list is not a claim that the inventory is complete. Core `admin-post.php` exposes dynamic action hooks, but no stock Core-specific static actions were found in the examined versions; extension-owned actions are classified separately. [JOOWP-110](https://jooservices.atlassian.net/browse/JOOWP-110) owns AJAX inventory, auth and behavior support. WordPress [documents its AJAX endpoint](https://developer.wordpress.org/plugins/javascript/ajax/) separately from the REST API.

Plugin-defined routes and actions, including SEO and commerce plugins, and WordPress.com APIs are **provider-owned** capabilities. The SDK may discover and call installed extension routes dynamically, while a typed adapter needs a separately approved contract and fixture. No particular third-party adapter has been approved as a blocker for the first *WordPress-supplied* API release. This does not promise typed coverage for all plugins.

## Version and runtime policy

Support the latest stable WordPress feature release and the two preceding feature releases, using the latest maintenance release of each. WordPress uses the first two numbers for a feature/major release and the third for maintenance ([version numbering](https://make.wordpress.org/core/handbook/about/how-the-release-cycle-works/version-numbering/)). At the decision date, the [official release archive](https://wordpress.org/download/releases/) lists **7.1.5, 7.0.9 and 6.9.12** as the newest maintenance releases of the applicable branches. Preview and release-candidate builds are outside the support promise. When the latest stable release changes, update the versioned inventories, fixtures, documentation and CI matrix together before claiming compatibility.

The SDK package requires PHP **8.5 or newer**. Its consumer verification matrix includes PHP **8.5 and 8.6**. The disposable WordPress server may run its own supported PHP image; it is not the SDK consumer PHP axis. Each matrix cell must verify the WordPress version actually running. Integration, smoke and independent Composer-consumer E2E run against disposable WordPress; release gates also require at least 85% coverage per production file and a behavioral scenario for every advertised SDK feature. The E2E must verify formatted post content through an independent WordPress read and a real public view when applicable. These are target gates, not a claim that implementation is finished.

## Transport decision

The owner's earlier “WebSocket” remark meant testing directly against a running WordPress site. It does **not** request a WebSocket feature. The SDK uses the relevant WordPress HTTP endpoints: JSON REST, XML-RPC where available, and other Core HTTP actions when inventoried. WordPress [Application Password authentication applies to REST and XML-RPC by default](https://developer.wordpress.org/reference/functions/wp_authenticate_application_password/); AJAX's cookie and nonce requirements need their own design and tests. The SDK must never imply that an Application Password alone authenticates an AJAX action.

## Rationale and delivery effects

| Decision | Reason | Required delivery evidence |
| --- | --- | --- |
| Latest stable WordPress plus two preceding feature releases | This is the owner-approved compatibility promise; the latest maintenance release in each branch contains the branch's current fixes. | Keep three versioned Core API manifests and exact-version disposable fixtures. Run the PHP 8.5/8.6 consumer matrix against each supported WordPress branch; review every manifest diff when a branch rolls forward. |
| All externally callable stock WordPress operations block the first release | The SDK promises a complete external WordPress abstraction, so merely discovering an operation or offering a generic request method is insufficient. | Give each operation a stable protocol/route/action identity, version availability, owner ticket, PHP contract, permission/error scenarios and independent live WordPress evidence. Release fails while any available Core identity remains unimplemented or unverified. |
| Plugin and WordPress.com adapters need separate approval | Their APIs are supplied by independently versioned providers, so WordPress's own release archive cannot define their availability or acceptance criteria. | Discover installed extension capabilities without promising typed support. A proposed typed adapter must name its provider, supported versions, fixture, consumer contract and business case in its own ticket before it can become a release gate. |
| PHP 8.5 minimum and PHP 8.6 consumer testing | PHP 8.5 is the package baseline; the owner additionally requested PHP 8.6 compatibility evidence. | Composer platform constraints and CI distinguish the SDK consumer runtime from the WordPress container runtime. Both PHP versions must run the applicable package and live-site checks. |
| No WebSocket feature | The owner clarified that the term meant live testing against WordPress, not a new network transport. | Do not add WebSocket code or a socket-related release gate; use disposable WordPress over the relevant HTTP protocol in integration and consumer E2E tests. |

For a disabled or absent operation, the manifest must record the site/version condition and the SDK must report unavailability without inventing a successful response. Authentication and permission proof is required separately from operation discovery. These effects guide [JOOWP-41](https://jooservices.atlassian.net/browse/JOOWP-41) and the implementation phase tickets; they do not assert that the current package already passes them.

## Open follow-ups

- [JOOWP-41](https://jooservices.atlassian.net/browse/JOOWP-41): finish the external Core API audit and keep the release inventory finite and machine checked.
- [JOOWP-110](https://jooservices.atlassian.net/browse/JOOWP-110): determine secure AJAX transport, per-action contracts and runtime evidence.
- Third-party typed adapters: propose a specific provider and business case in a separate ticket before making it a release blocker.

No implementation ticket may mark an operation complete solely because it appears in a versioned inventory.
