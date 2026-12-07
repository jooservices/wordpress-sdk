# Block-theme global styles and variations

`SiteClient::themeStyles()` reads the stock WordPress REST routes for a block
theme's resolved global styles and its bundled style variations. It works from
an external PHP application with an Application Password. It does not require
the JOOservices Core plugin or access to the WordPress database.

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient(
    new SiteConfig('https://example.com'),
    credentials: new ApplicationPassword($username, $applicationPassword),
);
$stylesheet = $site->themes()->list(['status' => ['active']])[0]->stylesheet;
$styles = $site->themeStyles()->get($stylesheet);
$variations = $site->themeStyles()->variations($stylesheet);
```

`get($stylesheet, $query)` returns `ThemeStyleRecord` with typed `settings`,
`styles`, nullable `title`/`version`, and the complete untouched REST `data`.
`variations($stylesheet, $query)` returns a list of the same record type. The
two routes advertise only `stylesheet` as a route argument. WordPress's global
`_fields` projection can be passed in `$query`; keep both `settings` and
`styles` in a projection, because they are the required record fields. A
stylesheet is a single theme directory or a `vendor/child` pair. Invalid
identifiers fail before the HTTP request.

WordPress requires `edit_theme_options` to read either route. A missing theme
maps to `wordpresssdk.resource.missing`; anonymous and lower-role reads map to
the SDK's unauthorized/forbidden errors. Malformed successful JSON maps to
`wordpresssdk.response.invalid`. The REST routes and permission checks come
from [WordPress's global styles controller](https://developer.wordpress.org/reference/classes/wp_rest_global_styles_controller/).

The installed Composer consumer uses a real active block theme on disposable
WordPress 7.1.5, 7.0.9 and 6.9.12. It checks live `OPTIONS` methods and
arguments, full theme and variation readback against an independent HTTP
client, a safe projection, lower-role denial and missing-theme behavior.
