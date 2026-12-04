# JOOservices WordPress SDK

Standalone PHP 8.5+ Composer package for applications that will talk to WordPress through its APIs. It has no runtime dependency on WordPress or its database. The project is developed under [JOOWP-1](https://jooservices.atlassian.net/browse/JOOWP-1) and is licensed under MIT.

This first package ticket, [JOOWP-7](https://jooservices.atlassian.net/browse/JOOWP-7), establishes Composer metadata, PSR-4 loading, the minimal `SiteClient` entry point and CI quality gates. HTTP requests, authentication, DTOs and resource APIs belong to later tickets; this package cannot call WordPress yet.

```bash
composer require jooservices/wordpress-sdk
```

```php
use JOOservices\WordPressSdk\SiteClient;

$client = new SiteClient('https://example.com');
```

The package enforces PHP 8.5+ and provides a PHP 8.5/8.6 CI matrix for Composer validation, static analysis, code style, unit coverage, dependency audit and an independent Composer consumer smoke test.

See [contributing guidance](docs/contributing.md) for development commands.

The [delivery plan](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24805448/SDK+Delivery+Plan+and+Decisions) tracks the planned phases. The documentation here describes implemented behavior unless explicitly marked as planned.

The approved release scope and compatibility policy are recorded in [ADR 0001](docs/decisions/0001-compatibility.md). Live WordPress verification in Docker is a planned delivery gate.
The shared Client, DTO and Exceptions package boundaries are recorded in [ADR 0002](docs/decisions/0002-shared-package-boundaries.md).
