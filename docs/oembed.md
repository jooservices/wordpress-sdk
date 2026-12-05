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
published post renders its formatted content. The oEmbed proxy, namespace
discovery and third-party provider integrations remain separate unmapped operations.
