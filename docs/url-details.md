# Block Editor URL details

`SiteClient::urlDetails()->get($url)` calls WordPress Core's authenticated
`GET /wp-block-editor/v1/url-details` endpoint from an external PHP program.
WordPress fetches the remote HTML page and extracts the title, favicon,
description and Open Graph image. The SDK returns a `UrlDetailsRecord` with
typed `title`, `icon`, `description` and `image`, plus complete untouched
`data`. It does not fetch the remote page itself or alter WordPress's parsed
values.

```php
$details = $site->urlDetails()->get('https://wordpress.org');
echo $details->title;
```

The SDK requires an absolute HTTP or HTTPS URL before making a request.
WordPress validates the URL and requires a user who can edit posts. A remote
site may return missing metadata as empty strings, and WordPress may cache
valid HTML for that URL. Authentication, permission and request failures use
the SDK's standard errors; malformed successful data uses
`wordpresssdk.response.invalid`.

The installed Composer consumer checks live `OPTIONS`, all four response
fields against independent raw REST, subscriber and anonymous denial, and a
fixed HTML page supplied only by the disposable WordPress fixture. It runs on
WordPress 7.1.5, 7.0.9 and 6.9.12, without depending on a changing public
page. See the owning WordPress
[`WP_REST_URL_Details_Controller`](https://developer.wordpress.org/reference/classes/wp_rest_url_details_controller/).
