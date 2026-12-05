# Classic menu items

`$site->menuItems()` manages individual `nav_menu_item` posts in classic menus. It uses the stock `wp/v2/menu-items` REST API and returns typed DTOs; the SDK does not connect to the WordPress database.

```php
use JOOservices\WordPressSdk\Dto\MenuItemWrite;

$item = $site->menuItems()->create(new MenuItemWrite(
    title: 'Documentation',
    type: 'custom',
    url: 'https://example.com/docs',
    menus: $menuId,
    menuOrder: 1,
));
$site->menuItems()->patch($item->id, new MenuItemWrite(parent: $otherItemId));
```

| SDK method | WordPress REST operation | Result |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/menu-items` | `Page<MenuItemRecord>` |
| `get(id, context, fields)` | `GET /wp/v2/menu-items/{id}` | `MenuItemRecord` |
| `create(MenuItemWrite)` | `POST /wp/v2/menu-items` | `MenuItemRecord` |
| `update(id, MenuItemWrite)` | `POST /wp/v2/menu-items/{id}` | `MenuItemRecord` |
| `replace(id, MenuItemWrite)` | `PUT /wp/v2/menu-items/{id}` | `MenuItemRecord` |
| `patch(id, MenuItemWrite)` | `PATCH /wp/v2/menu-items/{id}` | `MenuItemRecord` |
| `delete(id, force)` | `DELETE /wp/v2/menu-items/{id}` | `MenuItemDeletion` |

`MenuItemWrite` exposes all 15 write fields advertised in WordPress 7.1.5, 7.0.9 and 6.9.12. `menus` is a classic menu term ID, `parent` is another menu-item ID (or zero for a root item), and `menuOrder` is the item's position. For linked posts or taxonomy terms, use `type`, `object` and `objectId`; for a custom link use `type: 'custom'` with `url`. `title` accepts a string or `['raw' => '...']`. `additional` forwards extension fields and rejects duplicates of typed fields.

`MenuItemRecord` types every stock response field and keeps unknown fields in `additional`. Nullable properties allow sparse `_fields` projections; the SDK always includes `id` so the record remains identifiable. `list` forwards the complete WordPress collection query surface, including `menus`, `menus_exclude`, order, status and pagination. WordPress decides capabilities and sanitization: in the consumer fixture it retains markup in the title but strips HTML tags from menu-item descriptions. The SDK preserves the actual WordPress response and maps HTTP errors to its stable exception codes.

Menu-item autosaves are outside JOOWP-164 and remain on the generic route client until their separate ticket. Menu locations, navigation posts and their history likewise have separate delivery slices. The installed Composer consumer verifies these seven operations against independent WordPress REST reads on the three supported WordPress versions.
