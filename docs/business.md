# Business scope

The SDK lets PHP applications outside WordPress use WordPress services through HTTP APIs. Consumers should use consistent PHP operations and DTOs without loading WordPress internals or connecting to its database. It must work in plain PHP and other PHP frameworks.

## User stories

1. As an application developer, I can configure a site and authenticate with an application password to call routes my account may access.
2. As an application developer, I can read, create, update and delete supported resources through predictable operations and response types.
3. As an application developer, I can distinguish transport, authentication, permission, unavailable-route and API errors without exposing credentials.
4. As a publisher, I can publish formatted block content and verify that WordPress stores and renders it intact.
5. As a maintainer, I can add a new route family without changing existing consumers.

The current foundation implements story 1 and parts of story 3 through a generic request. The remaining stories need resource APIs and broader verification before being claimed complete.

The owner's release gate is 100% of externally callable operations supplied by WordPress itself on supported installations. Each REST route and method, built-in Abilities operation and XML-RPC method needs a documented SDK operation and one-by-one live behavioral test. A generic caller does not count as completed support for an available built-in operation. Genuine version- or site-unavailable capabilities are documented with evidence. See the [external API scope and developer ticket map](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24871163/SDK+External+API+Scope+and+Delivery+Contract).

WordPress remains the authority for permissions, sanitization, schemas and rendering. The release scope covers externally callable APIs supplied by WordPress itself, including its REST routes, the built-in Abilities REST API (WordPress 6.9+) and XML-RPC where enabled. The versioned operation inventory and eight-cell compatibility matrix are in place, but most operations still lack complete typed SDK behavior and tests. Plugin routes, including SEO plugins, require discovery and installed plugin fixtures and are not WordPress-supplied APIs; no typed third-party adapter is currently approved as a blocker for the WordPress-supplied first release. The SDK is independent of the separate JOOservices WordPress Core framework project. Direct database access and private WordPress PHP APIs are outside the SDK contract. The package is free and MIT licensed.
