# Widget CRUD

JOOWP-180 covers the seven stock `wp/v2/widgets` REST operations. The SDK runs outside WordPress and uses Application Password authentication. The WordPress account needs `edit_theme_options`; anonymous and subscriber requests are denied by the stock fixture.

```php
use JOOservices\WordPressSdk\Dto\WidgetWrite;

$widgets = $site->widgets();
$html = '<p>Tiếng Việt <strong>đúng</strong></p>';
$created = $widgets->create(WidgetWrite::raw('text', 'wp_inactive_widgets', [
    'title' => 'Example', 'text' => $html,
]));
$id = $created->id;
$saved = $widgets->get($id, ['context' => 'edit']);
assert($saved->instance['raw']['text'] === $html);

$widgets->patch($id, new WidgetWrite(instance: [
    'raw' => ['title' => 'Example', 'text' => '<p>Updated <em>format</em></p>'],
]));
$widgets->delete($id); // force=true; removes the widget
```

| SDK method | WordPress operation | Result |
| --- | --- | --- |
| `list(query)` | `GET /wp/v2/widgets` | `list<WidgetRecord>` |
| `get(id, query)` | `GET /wp/v2/widgets/{id}` | `WidgetRecord` |
| `create(write)` | `POST /wp/v2/widgets` | `WidgetRecord` |
| `update(id, write)` | `POST /wp/v2/widgets/{id}` | `WidgetRecord` |
| `replace(id, write)` | `PUT /wp/v2/widgets/{id}` | `WidgetRecord` |
| `patch(id, write)` | `PATCH /wp/v2/widgets/{id}` | `WidgetRecord` |
| `delete(id, force)` | `DELETE /wp/v2/widgets/{id}` | `WidgetDeletion` |

`WidgetWrite` supports the stock fields `id`, `id_base`, `sidebar`, `instance` and `form_data`, plus extension fields in `additional`. Supply either `instance` or `form_data`; the SDK rejects both in one write because WordPress silently gives `instance` precedence. `WidgetWrite::raw()` wraps ordinary settings in the required `instance.raw` envelope. For widget types that do not allow raw instances, obtain `encoded` and `hash` from [widget type encoding](widget-types.md) and pass that instance, or supply URL-encoded `form_data`. Sending settings directly as `instance` without the envelope does not save them on stock WordPress.

`WidgetRecord` maps `id`, `id_base`, `sidebar`, `rendered`, `rendered_form` and `instance`; extension fields remain in `additional`. Sparse `_fields` can omit the ID in a collection response, so `id` is nullable there. An item read supplies its known route ID when the response omits it. `rendered_form` and `instance` appear only in edit context and may be null. WordPress returns empty `rendered` HTML for widgets in `wp_inactive_widgets`; use an edit-context read to verify stored settings. The SDK preserves supplied HTML without reformatting it. `delete(id, false)` moves a widget to inactive storage and returns `deleted=false`; the default `delete(id)` forces removal and returns the previous record.

The installed Composer consumer checks live OPTIONS, independent REST readback, all three update verbs, `form_data`, Vietnamese HTML persistence, sparse reads, permissions, both deletion modes and cleanup on WordPress 7.1.5, 7.0.9 and 6.9.12.
