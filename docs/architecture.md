# Architecture

```mermaid
flowchart LR
    A[Consumer PHP application] --> B[SiteClient]
    B --> H[SiteDiscovery]
    H --> C
    B --> C[RequestExecutor]
    C --> D[jooservices/client PSR-18 transport]
    D --> E[WordPress REST API]
    C --> F[RestResponse DTO]
    C --> G[WordPressSdkException]
```

`SiteConfig` validates the site URL and REST root. `SiteClient` is the public entry point; its application-password factory discovers the REST root from a HEAD `Link` header. `RequestExecutor` encodes route, query and JSON body with PSR-7 messages; the PSR-18 client performs transport. The response boundary decodes JSON into a `jooservices/dto` response type. Errors use `jooservices/exceptions` context-aware exceptions with stable SDK codes. There is no WordPress runtime or database dependency.

The PSR-18 constructor permits transport substitution in tests and framework adapters. `SiteDiscovery` uses the same executor for the REST index and route `OPTIONS`, returning `RestIndex` and `RouteCapability` DTOs. It separates advertised route methods from methods allowed for the current identity, and makes no cross-site or cross-user cache. Future resource clients should share the executor and expose typed request and response contracts without duplicating authentication, HTTP encoding or error mapping. Route availability depends on the installation, so discovery must be explicit. No Laravel container, Eloquent model or WordPress PHP function is required.

Current limitations: route schemas are returned as raw WordPress data without a typed schema model; retries, pagination iterators, typed resource clients and binary uploads are not implemented. The generic JSON request is the only resource operation exposed.

The full product scope also includes WordPress-supplied XML-RPC operations and the Abilities REST surface. XML-RPC will need its own transport and response adapter; it should not be forced through the JSON REST executor. Both are unimplemented in this foundation.
