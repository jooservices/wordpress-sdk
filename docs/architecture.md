# Architecture

```mermaid
flowchart LR
    A[Consumer PHP application] --> B[SiteClient]
    B --> C[RequestExecutor]
    C --> D[jooservices/client PSR-18 transport]
    D --> E[WordPress REST API]
    C --> F[RestResponse DTO]
    C --> G[WordPressSdkException]
```

`SiteConfig` validates the base URL and produces the REST root. `SiteClient` is the public entry point. `RequestExecutor` encodes route, query and JSON body with PSR-7 messages; the PSR-18 client performs transport. The response boundary decodes JSON into a `jooservices/dto` response type. Errors use `jooservices/exceptions` context-aware exceptions with stable SDK codes. There is no WordPress runtime or database dependency.

The PSR-18 constructor permits transport substitution in tests and framework adapters. Future resource clients should share the executor and expose typed request and response contracts without duplicating authentication, HTTP encoding or error mapping. Route availability depends on the installation, so discovery must be explicit. No Laravel container, Eloquent model or WordPress PHP function is required.

Current limitations: URL discovery, route schemas, retries, pagination iterators, typed resource clients and binary uploads are not implemented. The generic JSON request is the only operation exposed.
