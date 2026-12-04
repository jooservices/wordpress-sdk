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
