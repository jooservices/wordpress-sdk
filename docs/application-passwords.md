# Application Password metadata (JOOWP-148)

`SiteClient::applicationPasswords()` reads the credentials owned by the currently authenticated WordPress user. Pass a positive user ID to address a specific user when WordPress permits it. The client exposes `list($context)`, `get($uuid, $context)` and `introspect($context)`. All three return typed metadata: the list returns `ApplicationPasswordCollection`, while item and introspection return `ApplicationPasswordRecord`.

```php
$passwords = $site->applicationPasswords();
$current = $passwords->introspect();
$one = $passwords->get($current->uuid);
$all = $passwords->list();
```

The record exposes `uuid`, `name`, `appId`, `created`, `lastUsed`, `lastIp` and `additional`. The generated credential secret is never part of a read record. If WordPress unexpectedly returns a secret in a read response, parsing fails with `wordpresssdk.response.invalid`. WordPress permissions still control which user's metadata can be read. An unauthenticated read produces `wordpresssdk.auth.unauthorized`; a forbidden cross-user read produces `wordpresssdk.auth.forbidden`.

JOOWP-148 owns only the three Core GET method identities: collection, item and introspection. Credential creation is JOOWP-149, updates are JOOWP-150, and revocation is JOOWP-151. No database connection is used; requests go through the WordPress REST API. The [WordPress Application Password REST reference](https://developer.wordpress.org/rest-api/reference/application-passwords/) describes the source API. The repository's versioned REST snapshots and operation ledger are the exact route and method contract tested by this SDK.

## One-time creation (JOOWP-149)

Use `create($name, $appId)` on the same resource. `name` must contain non-whitespace text; `appId` is optional and, when supplied, must be a UUID or an empty string as WordPress permits. The result is `ApplicationPasswordCreated`: `metadata` is the normal read-only record, and `revealPassword()` explicitly returns the generated secret or `null` if the server omitted it.

```php
$created = $site->applicationPasswords()->create('My integration');
$secret = $created->revealPassword(); // Save it securely now; WordPress will not return it again.
$uuid = $created->metadata->uuid;
```

The one-time result omits the secret from `toArray()`, JSON output, debug dumps, `var_export()` and DTO comparisons; it rejects copying and PHP serialization. Never log or persist the full HTTP response from a raw `SiteClient::request()` call. A later `list()` or `get()` returns only metadata. Creation maps exactly the collection POST operation in the Core ledger. Update and revocation methods are below.

## Metadata updates (JOOWP-150)

Call `update($uuid, $name)` for POST, `replace(...)` for PUT, or `patch(...)` for PATCH. The name must contain non-whitespace text. Each method returns `ApplicationPasswordRecord` metadata, never the generated password; a secret in an unexpected update response is rejected as invalid data. WordPress lists `app_id` among the update route arguments, but its controller deliberately omits that field when updating an existing credential, and its storage method only changes `name`. Set `app_id` at creation; it cannot be changed by these WordPress Core update routes. The SDK therefore does not offer a misleading update argument for it.

```php
$record = $site->applicationPasswords()->update($uuid, name: 'Renamed integration');
$record = $site->applicationPasswords($userId)->replace($uuid, name: 'New name');
$record = $site->applicationPasswords()->patch($uuid, name: 'Final name');
```

JOOWP-150 maps only the three item update method identities. Current-user and authorized numeric-user paths share the same methods; WordPress enforces permission.

## Revocation (JOOWP-151)

Use `delete($uuid)` to revoke one credential. It returns `ApplicationPasswordDeletion` with `deleted === true` and a typed `previous` metadata record. Use `deleteAll()` to revoke every credential for the addressed user. It returns `ApplicationPasswordBulkDeletion` with `deleted === true` and the number revoked in `count`. These calls are permanent. They accept `me` by default or an authorized numeric user ID; WordPress enforces permissions.

```php
$one = $site->applicationPasswords()->delete($uuid);
$all = $site->applicationPasswords($temporaryUserId)->deleteAll();
```

The generated secret is never present in the deletion DTOs. A server response that unexpectedly contains one is rejected. Revoked credentials stop authenticating immediately; the consumer E2E tests this against disposable WordPress sites. Bulk revocation should be used only after the application has selected the intended user, because it also revokes the credential currently used for authentication when it belongs to that user. JOOWP-151 maps exactly the two Core DELETE method identities in the operation ledger.
