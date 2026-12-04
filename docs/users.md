# Read-only users (JOOWP-19)

The standalone SDK reads WordPress users through Core REST. WordPress applies its own context, visibility and capability rules. User create, update and delete belong to [JOOWP-147](https://jooservices.atlassian.net/browse/JOOWP-147); Application Password management belongs to [JOOWP-148](https://jooservices.atlassian.net/browse/JOOWP-148).

```php
$me = $site->users()->me('edit');
$authors = $site->users()->list(['who' => 'authors', 'per_page' => 10]);
$profile = $site->users()->get($me->id, 'edit', ['name', 'email']);
```

| SDK method | WordPress Core REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/users` | `Page<UserRecord>` |
| `get(id, context, fields)` | `GET /wp/v2/users/{id}` | `UserRecord` |
| `me(context, fields)` | `GET /wp/v2/users/me` | `UserRecord` |

`UserRecord` types all 18 Core response fields other than `password`: identity, profile, avatar URLs, roles, capabilities and metadata. Fields omitted by `view`/`embed`/`edit` context or `_fields` projection are `null`. Registered extension fields remain in `additional`. An unexpected Core password or Application Password field makes the DTO reject the response without including its contents in the exception. The shared request executor does not include WordPress error bodies or credentials in public exceptions.

The SDK forwards the collection arguments that all three supported WordPress versions advertise: `capabilities`, `context`, `exclude`, `has_published_posts`, `include`, `offset`, `order`, `orderby`, `page`, `per_page`, `roles`, `search`, `search_columns`, `slug`, and `who`. `list()` returns one page or an offset window and preserves WordPress totals. `page()` uses the shared paginator and rejects `page`/`offset` in its filter argument. `_fields` projections include `id` automatically so a typed record remains identifiable. Caller-supplied unknown arguments are sent to WordPress, which owns their validation.

The installed Composer consumer checks the three GET routes and their live OPTIONS arguments, collection filters, paging, projected item and current-user fields, administrator/subscriber/anonymous permissions, missing users and independent cURL REST readback on WordPress 7.1.5, 7.0.9 and 6.9.12. The Core operation ledger maps exactly these three GET identities to JOOWP-19; write identities remain unimplemented until their own tickets pass the same gates.
