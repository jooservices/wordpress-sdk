# WordPress SDK contributor instructions

This repository belongs to the JOOservices WordPress project. Read the
approved scope in [JOOWP-1](https://jooservices.atlassian.net/browse/JOOWP-1)
and the [SDK architecture](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24969217/SDK+Architecture+and+Infrastructure).

- Develop with PHP 8.5; the package runs outside WordPress and uses its APIs.
- Work from `develop` on a ticket branch in this checkout. Do not use worktrees
  or AI Flow for this project.
- Reuse `jooservices/client`, `jooservices/dto` and
  `jooservices/exceptions` rather than duplicating their contracts.
- Run `make precheck` before a PR and `make verify` before merge. A PR merges
  only when every required check is green and valid review feedback is resolved.
- Follow the engineering principles and public contribution rules in
  [docs/contributing.md](docs/contributing.md).
- Never commit credentials or target a production WordPress site in tests.
