# Block-theme navigations

`SiteClient::navigations()` manages WordPress `wp_navigation` records through
the stock `wp/v2/navigation` REST route. These are block-theme navigation
records, separate from the classic menu, menu-item and menu-location APIs.
The SDK is an external Composer package and does not access the WordPress
database.

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;

$navigation = $site->navigations()->create(new ContentWrite(
    title: 'Main navigation',
    content: '<!-- wp:navigation-link {"label":"Home","url":"https://example.com"} /-->',
    status: 'draft',
));
$saved = $site->navigations()->get($navigation->id, 'edit');
$markup = $saved->content?->raw;
$page = $site->navigations()->list(['context' => 'edit', 'status' => 'draft']);
$site->navigations()->patch($navigation->id, new ContentWrite(title: 'Updated navigation'));
$site->navigations()->delete($navigation->id, force: true);
```

The typed client inherits the [content resource methods](content-resources.md):
`create`, `get`, `list`, `page`, `update` (POST), `replace` (PUT), `patch`
and `delete`. `ContentRecord::type` is `wp_navigation`; uncommon fields such
as `template` remain in `additional`. `RawRenderedField::raw` contains the
stored block markup; `rendered` is WordPress output and may differ. Use
`context=edit` with sufficient permission to read raw content. The SDK
preserves the exact submitted markup and does not convert it to HTML.

WordPress OPTIONS advertises collection `GET`/`POST` and item
`GET`/`POST`/`PUT`/`PATCH`/`DELETE` on 7.1.5, 7.0.9 and 6.9.12. Collection
filters include `context`, `page`, `per_page`, `status`, `search`, `include`,
`offset` and ordering. Item reads accept `context` and `password`; create
and update fields include `title`, `content`, `status`, `slug`, `date`,
`date_gmt`, `password` and `template`. Extra documented fields go in
`ContentWrite::additional`. WordPress enforces permissions and validation;
the SDK maps 401, 403, 404 and validation failures to its stable exception
codes. IDs must be positive, and sparse `_fields` responses remain sparse
apart from the required `id` identity field.

The installed Composer consumer checks live OPTIONS, each of the seven
route/method identities, create/list/get/update/delete, independent REST
readback of Unicode block markup, anonymous and subscriber denials, missing
IDs and cleanup on all three audited WordPress versions. Navigation
revisions, autosaves and the block-editor navigation fallback route are
tracked separately under JOOWP-22. See the [WordPress navigation REST
reference](https://developer.wordpress.org/rest-api/reference/wp_navigations/).
