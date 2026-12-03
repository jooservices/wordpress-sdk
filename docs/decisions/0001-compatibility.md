# ADR 0001: WordPress compatibility and transport

Status: partially decided on 2026-12-03 by the owner. Related issue: [JOOWP-6](https://jooservices.atlassian.net/browse/JOOWP-6).

The SDK targets the latest stable WordPress feature release and the two preceding WordPress feature releases, using the newest maintenance release in each branch. WordPress calls the first two numbers a major release; the third is a minor maintenance release ([version numbering](https://make.wordpress.org/core/handbook/about/how-the-release-cycle-works/version-numbering/)). At this decision date, the [official release archive](https://wordpress.org/download/releases/) identifies the branches as **7.1.x, 7.0.x and 6.9.x**. The policy rolls forward when a newer stable feature release ships. Preview and release candidate builds are outside the support promise.

WordPress integration uses the REST API over HTTP(S). The owner's earlier WebSocket remark meant direct testing against a running WordPress site; no WebSocket transport or feature is required.

CI tests the package on PHP 8.5 and 8.6 against WordPress 7.1.5, 7.0.4 and 6.9.4 using the newest observed maintenance release in each selected branch. The WordPress server image uses PHP 8.5 in every combination; the SDK consumer runtime is the PHP matrix axis. When a new stable WordPress feature or maintenance release ships, update the fixture inventories and matrix together. The choice of release-blocking third-party adapters remains pending; this ADR does not grant scope to a particular SEO plugin or WordPress.com/WooCommerce adapter.
