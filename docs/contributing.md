# Contributing

Use PHP 8.5, PSR-4 namespaces under `JOOservices\WordPressSdk`, strict types and the configured PHPCS/PHPStan rules. Keep transport, DTOs and exception concerns in their existing packages; add SDK behavior only when it belongs at the WordPress API boundary. Prefer narrow classes with explicit dependencies. Public behavior needs unit scenarios and a real WordPress integration scenario when the contract depends on WordPress.

Create a ticket branch from `develop` in this checkout. Run `make precheck` for fast feedback and `make verify` with the disposable WordPress stack before proposing a merge. CI must pass and every valid review comment must be resolved; explain invalid feedback in its PR thread. Never commit `.env.test`, application passwords or generated coverage files.

New resource support should document route availability, authorization, request validation, pagination, errors, examples and version compatibility. Include an independent consumer E2E scenario for user-visible behavior. Do not claim coverage from a generic route call alone.

Apply SOLID, DRY, KISS and YAGNI: give each class one responsibility, depend on narrow contracts, share rules instead of copying them, and add extension points only for a demonstrated need. Keep external requests bounded and fail with contextual errors. Do not suppress static analysis or tests. Every changed source file needs complete line and branch test evidence before release; the current repository gate enforces lines, while branch measurement remains a tracked release requirement. The PR template's `scripts/dev/check final` command runs the same full local `make verify` gate as CI.
