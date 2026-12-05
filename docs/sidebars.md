# Sidebar reads and widget order

JOOWP-181 covers the five stock `wp/v2/sidebars` REST operations. The SDK runs outside WordPress with an Application Password; the account needs `edit_theme_options`. Sidebars are registered by a theme or plugin inside WordPress. The stock REST API can list/get them and change their ordered widgets, but cannot create or delete sidebar registrations.

**Sidebar writes replace the entire widget list.** Include every existing widget ID that must remain assigned. Omitted IDs move to `wp_inactive_widgets`.

```php
use JOOservices\WordPressSdk\Dto\SidebarWrite;

$sidebars = $site->sidebars();
$all = $sidebars->list(['context' => 'edit']);
$sidebar = $sidebars->get('sidebar-1');
$saved = $sidebars->update('sidebar-1', new SidebarWrite(['text-2', 'block-3'])); // full desired list
assert($saved->widgets === ['text-2', 'block-3']);
```

| SDK method | Stock REST operation | Result |
| --- | --- | --- |
| `list(query)` | `GET /wp/v2/sidebars` | `list<SidebarRecord>` |
| `get(id, query)` | `GET /wp/v2/sidebars/{id}` | `SidebarRecord` |
| `update(id, write)` | `POST /wp/v2/sidebars/{id}` | `SidebarRecord` |
| `replace(id, write)` | `PUT /wp/v2/sidebars/{id}` | `SidebarRecord` |
| `patch(id, write)` | `PATCH /wp/v2/sidebars/{id}` | `SidebarRecord` |

`SidebarRecord` maps `id`, `name`, `description`, `class` as `cssClass`, `status`, `widgets`, `before_widget`, `after_widget`, `before_title`, and `after_title`. Extension fields remain in `additional`. Sparse `_fields` projections can omit every field from collection items; item reads keep the known route ID. The schema allows a widget entry to be a string ID or an object, and read DTOs preserve either shape. The live controller update path works on widget IDs, so `SidebarWrite` accepts an ordered list of unique ID strings. Passing an empty list removes widgets from that sidebar; WordPress moves omitted widgets to `wp_inactive_widgets`. Assigning an ID here removes it from its previous sidebar. Read current widget IDs before replacing the list, since the write is a full list assignment even with PATCH. WordPress may list a registered sidebar ID containing punctuation such as `footer.sidebar`, while its item route only accepts alphanumeric, underscore or hyphen IDs; such an ID can be listed but cannot be addressed through the stock item route.

The disposable fixture registers `joowp_sdk_sidebar` through a WordPress MU plugin. Its status is `inactive` under the block theme, as WordPress Core defines, but its widget order is still writable. WordPress 7.0.9 may populate a newly registered sidebar with existing block widgets on first read; the consumer captures those IDs, preserves them during writes and restores them in cleanup. The installed Composer consumer checks the live OPTIONS contract, POST/PUT/PATCH order, independent REST readback of widget IDs and Vietnamese HTML, sparse reads, permission denials and cleanup across WordPress 7.1.5, 7.0.9 and 6.9.12.
