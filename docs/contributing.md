# Contributing

Use PHP 8.5+, PSR-4 namespaces under `JOOservices\WordPressSdk`, strict types and the configured PHPCS/PHPStan rules. Keep transport, DTOs and exception concerns in their existing packages; add SDK behavior only when it belongs at the WordPress API boundary. Prefer narrow classes with explicit dependencies. Public behavior needs unit scenarios and a real WordPress integration scenario when the contract depends on WordPress.

Create a ticket branch from `develop` in this checkout and keep one ticket per PR. Run `make precheck` for fast feedback and `make verify` before proposing a merge. The package foundation needs no WordPress fixture; later API tickets must verify against disposable WordPress. CI must pass and every valid review comment must be resolved; explain invalid feedback in its PR thread. Never commit `.env.test`, application passwords or generated coverage files.

New resource support should document route availability, authorization, request validation, pagination, errors, examples and version compatibility. Include an independent consumer E2E scenario for user-visible behavior. Do not claim coverage from a generic route call alone.

The versioned external-API inventory in `resources/wordpress/` is the release gate. `make inventory-check` (part of `precheck` and `verify`) proves the snapshots and `operation-ledger.csv` stay coherent. To refresh the live fixture, run `tools/test-wordpress up VERSION`, `tools/export-live-inventory VERSION` and `tools/export-core-source-map`; the static source inventory is rebuilt by `tools/fetch-wordpress` and `tools/export-core-source-inventory`. See [the API audit](api-audit.md) for the evidence model.
