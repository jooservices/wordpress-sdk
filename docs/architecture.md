# Architecture

```mermaid
flowchart LR
    A[Consumer PHP application] --> B[SiteClient]
    B --> H[SiteDiscovery]
    H --> C
    B --> C[RequestExecutor]
    C --> D[jooservices/client PSR-18 transport]
    D --> E[WordPress REST API]
    C --> F[ApiResponse / RestResponse DTO]
    B --> P[Paginator / Page DTO]
    P --> C
    C --> G[WordPressSdkException]
```

`SiteConfig` validates the site URL and REST root. `SiteClient` is the public entry point; its application-password factory discovers the REST root from a HEAD `Link` header. `RequestExecutor` encodes route, query, JSON body and media stream with PSR-7 messages; the PSR-18 client performs transport. The response boundary decodes JSON into a `jooservices/dto` response type. Errors use `jooservices/exceptions` context-aware exceptions with stable SDK codes. The shared package redacts structured context, but does not rewrite arbitrary `previous` exception messages; the SDK therefore omits raw PSR-18 transport causes from public request and discovery failures to prevent URL or credential leakage when callers stringify an exception. There is no WordPress runtime or database dependency.

Network settings live in the immutable per-site config. The application-password factory passes timeouts and disabled redirects to `jooservices/client`, with optional retry restricted to GET, HEAD and OPTIONS. The default is one attempt. Its optional transport argument allows an explicit capability-aware transport for tests or specialized consumers. `RequestExecutor` and REST-root discovery attach a fresh random correlation ID; request errors expose the ID in redacted context. Injected PSR-18 clients remain responsible for their own timeout, redirect and retry behavior.

Media creation lives in `MediaUploadsClient`, reached through `SiteClient::media()->uploads()`. `UploadBodyFactory` validates filename, MIME and optional size, then owns a seekable copy of the caller's current stream position; a seekable caller stream is restored afterward. `MediaClient` handles reads, metadata writes, image edit, post-processing and deletion. Both clients use the same `RequestExecutor`; binary bytes never enter the JSON encoder. The typed `MediaRecord`, `MediaWrite` and `MediaDeletion` preserve WordPress extension fields through `additional`. This split keeps attachment transport separate from attachment management while allowing either binary or multipart uploads and the 7.1 URL-based variant.

The PSR-18 constructor permits transport substitution in tests and framework adapters. `SiteDiscovery` uses the same executor for the REST index and route `OPTIONS`, returning `RestIndex` and `RouteCapability` DTOs. It separates advertised route methods from methods allowed for the current identity, and makes no cross-site or cross-user cache. `ApiResponse` is the immutable general JSON response contract; the existing `RestResponse` name extends it for REST callers. JSON scalars are retained because not every externally callable operation returns an object or collection. Discovery and pagination validate their narrower expected shapes. `Paginator` reissues page requests through the configured executor, preserving caller filters; it extracts only page numbers from WordPress `Link` headers, never follows their URLs. `Page` contains the items and header/link-derived metadata. `RawRenderedField` keeps edit-only `raw`, public `rendered`, optional `protected`, and unknown field keys separately. The new `PostsClient` and `PagesClient` share `ContentResourceClient` for CRUD and pagination. `ContentWrite` sends explicit common fields plus type-specific fields; `ContentRecord` types common response fields, keeps raw/rendered fields separate and preserves every other WordPress field in `additional`. `ContentDeletion` distinguishes Trash from permanent removal. Resource clients reuse the same executor and error mapping; future resource clients should follow that boundary. Route availability depends on the installation, so discovery must be explicit. No Laravel container, Eloquent model or WordPress PHP function is required.

`SiteDiscovery::postType()` validates the type metadata and collection capability before creating `PostTypeClient`. Its route comes from WordPress metadata, allowing a custom namespace and base. `ContentResourceClient` supplies shared CRUD and creates `RevisionsClient` and `AutosavesClient` for a parent ID. `HistoryResourceClient` checks each concrete route with `OPTIONS`, validates pagination and maps revision/autosave payloads to `RevisionRecord`. Registration and authorization are separate: a registered DELETE can still fail with WordPress 403. The optional `sdk_book`/`sdk_note` fixture plugin proves both available and absent history routes without changing the stock API inventory.

Current limitations: route schemas are returned as raw WordPress data without a typed schema model. Generic pagination still yields decoded collection arrays, while typed content pagination yields `ContentRecord` values. Default WordPress denies revision deletion with `rest_cannot_delete` for this fixture identity; the optional test plugin grants delete capability only for `sdk_book` revisions whose parent the user may delete, proving the SDK success path. This fixture policy is not shipped to consumers. Exhaustive per-argument behavior and other resource families remain open. A green CRUD scenario is not proof that every route and query variant is complete.

The full product scope also includes WordPress-supplied XML-RPC operations and the Abilities REST surface. XML-RPC will need its own transport and response adapter; it should not be forced through the JSON REST executor. Both are unimplemented in this foundation.
