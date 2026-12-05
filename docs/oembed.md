# WordPress oEmbed

JOOWP-168 covers stock WordPress `GET /oembed/1.0/embed` in JSON and XML formats. The
standalone SDK fetches an embed representation for a published WordPress URL;
WordPress decides whether that URL is embeddable. This is a read-only API.

```php
$embed = $site->oEmbed()->embed('https://example.com/a-published-post/', maxWidth: 600);
echo $embed->html;

$xmlResponse = $site->oEmbed()->embedXml('https://example.com/a-published-post/');
$xml = $xmlResponse->body;
```

`OEmbedResult` exposes `type`, `version`, `title`, `html`, `width`, `height`,
`providerName`, `providerUrl` and `additional` for other provider fields. The
SDK returns the exact `html` string from the JSON response. For XML, `embedXml()`
returns the standard SDK `HttpResult` DTO with the unmodified XML body, status,
headers and request ID; callers may parse XML with their chosen PHP XML library.
The SDK does not parse,
sanitize, rewrite or render that HTML. Treat it as remote site content when
displaying it in an application. The endpoint's optional `maxwidth` is exposed
as `maxWidth`; leaving it out uses WordPress's default. Only absolute HTTP(S)
URLs without embedded credentials or fragments are accepted. Invalid input
raises `wordpresssdk.request.invalid`; an unknown/non-embeddable URL returns
WordPress's `wordpresssdk.resource.missing`; malformed JSON or an invalid
document raises `wordpresssdk.response.invalid`.

WordPress Core generates a fresh 10-character secret in the iframe HTML for
each request ([Core source](https://developer.wordpress.org/reference/functions/get_post_embed_html/)).
Consequently, two independent requests for the same post normally produce
different HTML. The installed-package consumer test compares the complete HTML
after normalizing only that secret, and unit tests verify that the SDK leaves
the received HTML byte-for-byte intact. XML gets the same independent-response
comparison, with only the generated secret normalized. The consumer also confirms that the
published post renders its formatted content. Namespace discovery is covered
by JOOWP-169. Third-party provider installation is outside the stock API contract.

## Authenticated proxy (JOOWP-170)

`GET /oembed/1.0/proxy` lets an authenticated WordPress user with `edit_posts`
ask WordPress to fetch oEmbed data for a URL. It is available through the same
`$site->oEmbed()` resource client:

```php
$proxy = $site->oEmbed()->proxy(
    'https://example.com/a-published-post/',
    maxWidth: 600,
    maxHeight: 400,
    discover: false,
);
echo $proxy->html;
$providerFields = $proxy->data;
```

`OEmbedProxyResult` requires an HTML string and preserves every provider field
in `data`; `providerName` is optional because classic embed handlers can return
a smaller document than normal oEmbed providers. No HTML or provider field is
rewritten. The SDK supports all five advertised request arguments: `url`,
`format`, `maxwidth`, `maxheight`, and `discover`. The PHP method names use
`maxWidth` and `maxHeight`; the format value is `json` or `xml`. WordPress Core
7.1.5 returned a JSON REST document even when `format: 'xml'` was sent to this
proxy route, so this method always returns a typed JSON document. The `format`
argument is still forwarded exactly as advertised. Inputs with a non-HTTP(S)
URL, credentials or fragment, nonpositive dimensions, or another format fail
before HTTP with `wordpresssdk.request.invalid`.

WordPress enforces `edit_posts`: anonymous callers receive
`wordpresssdk.auth.unauthorized`, and users without that capability receive
`wordpresssdk.auth.forbidden`. A URL that WordPress cannot embed becomes
`wordpresssdk.resource.missing`; a malformed success document becomes
`wordpresssdk.response.invalid`. Provider retrieval, classic fallback, and
caching are WordPress behavior. The installed-package consumer verifies the
live OPTIONS argument contract, exact provider metadata (apart from Core's
fresh iframe secret), role boundaries, errors and the rendered source post on
the supported WordPress matrix.
