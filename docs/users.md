# Users (JOOWP-19, JOOWP-147)

The standalone SDK reads and writes WordPress users through Core REST. WordPress applies its own context, visibility and capability rules. Application Password management belongs to [JOOWP-148](https://jooservices.atlassian.net/browse/JOOWP-148).

```php
use JOOservices\WordPressSdk\Dto\UserWrite;

$me = $site->users()->me('edit');
$authors = $site->users()->list(['who' => 'authors', 'per_page' => 10]);
$profile = $site->users()->get($me->id, 'edit', ['name', 'email']);

$created = $site->users()->create(new UserWrite(
    username: 'editor2',
    email: 'editor2@example.com',
    password: $secret,
    roles: ['editor'],
));
$changed = $site->users()->patch($created->id, new UserWrite(name: 'Editor Two'));
$deleted = $site->users()->delete($created->id, reassign: $me->id);
```

| SDK method | WordPress Core REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/users` | `Page<UserRecord>` |
| `get(id, context, fields)` | `GET /wp/v2/users/{id}` | `UserRecord` |
| `me(context, fields)` | `GET /wp/v2/users/me` | `UserRecord` |
| `create(write)` | `POST /wp/v2/users` | `UserRecord` |
| `update(id, write)` / `replace(id, write)` / `patch(id, write)` | `POST` / `PUT` / `PATCH /wp/v2/users/{id}` | `UserRecord` |
| `updateMe(write)` / `replaceMe(write)` / `patchMe(write)` | `POST` / `PUT` / `PATCH /wp/v2/users/me` | `UserRecord` |
| `delete(id, reassign)` | `DELETE /wp/v2/users/{id}` | `UserDeletion` |
| `deleteMe(reassign)` | `DELETE /wp/v2/users/me` | `UserDeletion` |

`UserRecord` types all 18 Core response fields other than `password`: identity, profile, avatar URLs, roles, capabilities and metadata. Fields omitted by `view`/`embed`/`edit` context or `_fields` projection are `null`. Registered extension fields remain in `additional`. An unexpected Core password or Application Password field makes the DTO reject the response without including its contents in the exception. The shared request executor does not include WordPress error bodies or credentials in public exceptions.

The SDK forwards the collection arguments that all three supported WordPress versions advertise: `capabilities`, `context`, `exclude`, `has_published_posts`, `include`, `offset`, `order`, `orderby`, `page`, `per_page`, `roles`, `search`, `search_columns`, `slug`, and `who`. `list()` returns one page or an offset window and preserves WordPress totals. `page()` uses the shared paginator and rejects `page`/`offset` in its filter argument. `_fields` projections include `id` automatically so a typed record remains identifiable. Caller-supplied unknown arguments are sent to WordPress, which owns their validation.

`UserWrite` maps all 13 stock write arguments: username, email, password, name, first/last name, URL, description, locale, nickname, slug, roles and meta. Registered extension arguments go in `additional`; reserved Core fields and `id` cannot be overridden there. Creation requires non-empty username, email and password. Updates forward partial fields without inventing defaults. The password is withheld from debug output and object serialization. Password-bearing SDK parameters are marked sensitive so captured PHP exception arguments are redacted. Keep the `UserWrite` object (including `var_export`) and its `toBody()` result out of application logs. `UserRecord` never exposes the password. Both deletion methods send `force=true` and require a positive reassignment user ID, because WordPress users have no trash.

The installed Composer consumer checks all three GET routes and nine write method identities on WordPress 7.1.5, 7.0.9 and 6.9.12. It verifies live OPTIONS contracts, administrator/subscriber/anonymous permissions, successful create/update/delete with independent cURL readback, current-user aliases, and cleanup of temporary users. The Core operation ledger maps the three reads to JOOWP-19 and nine writes to JOOWP-147. WordPress [Users REST reference](https://developer.wordpress.org/rest-api/reference/users/) defines the underlying route arguments and deletion behavior.
