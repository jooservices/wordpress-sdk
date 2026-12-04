# Taxonomy, post type and status definitions (JOOWP-123)

The standalone SDK reads WordPress's three stock definition families without a database connection. `SiteClient::taxonomies()`, `postTypes()` and `statuses()` each expose `list(filters)` and `get(slug, context)`. Collections are keyed by slug in `DefinitionCollection::items`; they are not paginated. The three typed records are `TaxonomyDefinition`, `PostTypeDefinition` and `StatusDefinition`. They name common fields and preserve all other fields in `additional`, including fields supplied by plugins or later WordPress versions. Absent optional fields remain `null`; they are not invented.

```php
$taxonomies = $site->taxonomies()->list(['context' => 'edit', 'type' => 'post']);
$category = $site->taxonomies()->get('category');
$post = $site->postTypes()->get('post', 'edit');
$publish = $site->statuses()->get('publish');
```

The [versioned contracts](rest-contracts.md) for WordPress 7.1.5, 7.0.9 and 6.9.12 advertise exactly six GET route/method identities. Taxonomy collection arguments are `context` and `type`; type and status collections advertise `context`. Each item GET advertises `context` plus its path key (`taxonomy`, `type` or `status`). `list()` forwards the advertised filters without setting a context by default. `get()` defaults to `view` context. Callers can request `edit` only when WordPress grants that capability. WordPress decides which registered definitions are visible; the SDK does not bypass visibility or permission checks.

Definition item slugs must be lower-case WordPress keys containing letters, digits, underscores or hyphens. Invalid keys fail locally with `wordpresssdk.request.invalid`. A missing definition returns the shared `wordpresssdk.resource.missing` or `wordpresssdk.route.unavailable` category according to WordPress's 404 response code. On the 7.1.5 fixture, requesting a registered taxonomy hidden from REST returns HTTP 403, surfaced as `wordpresssdk.auth.forbidden`. HTTP 401/403 otherwise remain `wordpresssdk.auth.unauthorized`/`wordpresssdk.auth.forbidden`; availability and visibility are decided by WordPress. Malformed successful responses fail as `wordpresssdk.response.invalid`. The SDK does not reveal WordPress error bodies in exception messages.

`make smoke` installs this repository as a Composer package into a separate consumer project. Its definition flow reads stock definitions and fixture-registered `sdk_book`/`sdk_genre`, checks each typed result against a separate cURL REST read, verifies the advertised GET arguments with live OPTIONS, tests hidden/missing/forbidden cases, and runs on all three supported versions in CI. The fixture plugin is activated only on the disposable test site and deactivated during cleanup.
