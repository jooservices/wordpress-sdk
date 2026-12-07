# Block-theme templates and template parts

`SiteClient::templates()` and `SiteClient::templateParts()` read the stock
WordPress REST collections and individual records from an external PHP
application. They use Application Password authentication and never access
WordPress's database directly.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient(
    new SiteConfig('https://example.com'),
    credentials: new ApplicationPassword($username, $applicationPassword),
);
$templates = $site->templates()->list(['context' => 'edit']);
$template = $site->templates()->get($templates[0]->id, ['context' => 'edit']);
$parts = $site->templateParts()->list(['context' => 'edit']);
$part = $site->templateParts()->get($parts[0]->id);
```

Both clients expose `list($filters)` and `get($id, $query)`. List accepts the
WordPress collection arguments `area`, `context`, `post_type` and `wp_id`;
item reads accept `context`. WordPress's global `_fields` projection also
works, but a projected record must retain `id` and `type` so the SDK can
validate its identity and resource kind. Each result is `TemplateRecord` with
typed `id`, `type`, `theme`, `slug`, `title`, `content`, `status`, `source`,
`origin`, `area` and `wpId`, plus complete untouched `data`. Optional fields
can be absent or null in WordPress's response. `title` and `content` use
`RawRenderedField`; the SDK does not reformat serialized block markup.

WordPress block-theme template IDs include two literal slashes between the
theme and slug, such as `twentytwentyfive//404`. Pass the `id` returned by
`list()` directly to `get()`; the SDK validates it and preserves those two
slashes in the REST path. URL-encoding the slashes causes stock WordPress to
return 404. A child stylesheet can contain one preceding slash, such as
`vendor/child//single`. Invalid IDs fail before HTTP. Missing and denied
reads map to the SDK's standard resource/authentication errors; malformed
successful responses map to `wordpresssdk.response.invalid`.

The installed Composer consumer verifies live `OPTIONS`, the complete
collection and one item of each kind against independent raw REST, exact
block markup preservation, projection, permissions, missing records and
Docker cleanup on WordPress 7.1.5, 7.0.9 and 6.9.12. These are read-only
operations; writes and history have separate tickets. See WordPress's
[`WP_REST_Templates_Controller`](https://developer.wordpress.org/reference/classes/wp_rest_templates_controller/)
for the owning REST contract.

## Resolve a fallback

`lookup($slug, $options)` is available on both clients. It forwards WordPress's
`slug`, `is_custom` and `template_prefix` arguments to the corresponding
`/lookup` route. The result is a `TemplateRecord` when WordPress finds a
fallback. The returned `type` is preserved: even
`templateParts()->lookup()` can return a `wp_template` record because
WordPress resolves the template hierarchy. The SDK does not coerce it into a
template part.

```php
$fallback = $site->templates()->lookup('404');
$custom = $site->templateParts()->lookup('product', [
    'is_custom' => true,
    'template_prefix' => 'page',
]);
```

When WordPress replies with HTTP 200 and an empty JSON object (`{}`), the SDK
returns `null` to mean no fallback. It does not turn that response into a 404
or manufacture a template. A malformed successful payload raises
`wordpresssdk.response.invalid`; invalid argument shapes fail before HTTP.
The installed Composer consumer checks a real fallback and the empty-object
case on all three supported WordPress versions, with raw REST readback and
permission tests.

## Write a block-theme template

`SiteClient::templateWrites()` covers the five stock write route-methods:
`POST /wp/v2/templates` and `POST`, `PUT`, `PATCH`, `DELETE` on one template
ID. It is separate from `templateParts()` because template-part writes are a
separate contract. The client accepts `TemplateWrite` and returns
`TemplateRecord` for create/update/replace/patch; delete returns
`TemplateDeletion` with the previous typed record. The SDK uses WordPress's
permanent deletion (`force=true`) and preserves the literal `//` in IDs.

```php
use JOOservices\WordPressSdk\Dto\TemplateWrite;

$blocks = '<!-- wp:paragraph --><p>Xin chào <strong>Việt Nam</strong></p><!-- /wp:paragraph -->';
$created = $site->templateWrites()->create(new TemplateWrite(
    slug: 'example',
    theme: 'twentytwentyfive',
    type: 'wp_template',
    title: 'Example',
    content: $blocks,
    status: 'publish',
));
$changed = $site->templateWrites()->patch($created->id, new TemplateWrite(content: $blocks));
$deleted = $site->templateWrites()->delete($created->id);
```

`TemplateWrite` exposes WordPress's stock `author`, `content`, `description`,
`slug`, `status`, `theme`, `title` and `type` fields, plus `additional` for
new server fields. It rejects duplicate fields and an `id` body override.
It forwards serialized block markup without parsing or formatting it. Use a
site with a block theme; WordPress itself enforces permissions and field
constraints. Invalid IDs fail before HTTP, while missing/denied resources and
malformed successful responses use the SDK's standard errors.

`SiteClient::templatePartWrites()` applies the same five methods to stock
`wp/v2/template-parts`. Its `TemplateWrite` also accepts `area`, such as
`header` or `footer`. WordPress stores the part as `wp_template_part`, and the
SDK validates that response type for create, update and deletion.

```php
$header = $site->templatePartWrites()->create(new TemplateWrite(
    slug: 'site-header',
    theme: 'twentytwentyfive',
    type: 'wp_template_part',
    area: 'header',
    content: $blocks,
));
$site->templatePartWrites()->patch($header->id, new TemplateWrite(content: $blocks));
$site->templatePartWrites()->delete($header->id);
```

The installed Composer consumer creates disposable templates and parts,
verifies live `OPTIONS`, and independently reads back exact `content.raw`
after every write. For parts it also verifies the `area` on create and every
update. It checks subscriber denial, missing resources, permanent deletion
and cleanup on WordPress 7.1.5, 7.0.9 and 6.9.12.
