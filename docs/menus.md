# Classic menus (JOOWP-163)

The standalone SDK manages WordPress `nav_menu` terms through the stock REST API. A menu is a container; menu items, registered locations, navigation posts and history belong to separate resource tickets. WordPress remains responsible for capabilities, term storage and route validation.

```php
use JOOservices\WordPressSdk\Dto\MenuWrite;

$menu = $site->menus()->create(new MenuWrite(name: 'Main menu', autoAdd: false));
$matches = $site->menus()->list(['search' => 'Main', 'per_page' => 10]);
$site->menus()->patch($menu->id, new MenuWrite(description: 'Primary navigation'));
$site->menus()->delete($menu->id);
```

| SDK method | Stock REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/menus` | `Page<MenuRecord>` |
| `create(MenuWrite)` | `POST /wp/v2/menus` | `MenuRecord` |
| `get(id, context, fields)` | `GET /wp/v2/menus/{id}` | `MenuRecord` |
| `update(id, MenuWrite)` | `POST /wp/v2/menus/{id}` | `MenuRecord` |
| `replace(id, MenuWrite)` | `PUT /wp/v2/menus/{id}` | `MenuRecord` |
| `patch(id, MenuWrite)` | `PATCH /wp/v2/menus/{id}` | `MenuRecord` |
| `delete(id)` | `DELETE /wp/v2/menus/{id}?force=true` | `MenuDeletion` |

`MenuWrite` provides `name`, `description`, `slug`, `locations`, `autoAdd` and `meta`. `additional` forwards item arguments such as `id` and rejects duplicates or unsupported `parent`. `MenuRecord` also types optional term fields `link`, `count`, `parent` and `taxonomy`, keeps other response fields in `additional`, and allows null for fields omitted by sparse `_fields` projections. `MenuDeletion::record` contains the previous menu state. `locations` names must be registered on the target theme; the SDK forwards them and lets WordPress validate them. The disposable consumer fixture registers one local location and verifies a nonempty assignment through independent REST.

The collection route advertises `context`, `exclude`, `hide_empty`, `include`, `offset`, `order`, `orderby`, `page`, `per_page`, `post`, `search` and `slug` on the three pinned WordPress releases. The SDK forwards each filter without changing its meaning. `page()` uses page-number pagination; `list(['offset' => N])` is a single offset window with no page-number navigation. Deletion is permanent because menus are terms and cannot be trashed.

The stock WordPress 7.1.5, 7.0.9 and 6.9.12 fixtures advertise `post` on the menu collection but reject `list(['post' => $postId])` with HTTP 403 even for an administrator. The SDK returns `wordpresssdk.auth.forbidden`; the installed consumer checks both the SDK error and the independent REST response. A route advertising an argument does not guarantee that the argument is usable for a given taxonomy and post.
