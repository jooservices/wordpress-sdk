# Server-side block rendering

JOOWP-160 implements both stock WordPress Core operations on `GET` and `POST /wp/v2/block-renderer/{name}`. They render an already registered **dynamic** block on the WordPress site. Static and unknown blocks return WordPress 404; the SDK does not register blocks or render HTML itself.

```php
use JOOservices\WordPressSdk\Dto\BlockRenderInput;

$input = new BlockRenderInput(
    name: 'core/latest-posts',
    attributes: ['postsToShow' => 3],
    context: 'edit',
    postId: 123,
);

$fromGet = $site->blockRenderer()->get($input);
$fromPost = $site->blockRenderer()->render($input);
$html = $fromPost->rendered;
```

`BlockRenderInput` validates the registered block name (`namespace/name`), `context` (`edit` only, per the route's OPTIONS schema) and top-level attribute map. It preserves nested attributes and can pass registered extra request fields through `additional`; reserved fields cannot be overridden. The four stock arguments are `name`, `attributes`, `context` and optional `post_id`. WordPress advertises `view` as its default context while its enum only permits `edit`, so the SDK sends `edit` explicitly. Empty attributes use WordPress's default. `get()` sends attributes as URL query parameters; `render()` sends them as JSON in a POST request. Both return a `BlockRenderResult` containing the exact `rendered` HTML string and any extra registered response fields.

WordPress requires permission to edit posts without `post_id`, or permission to edit the selected post when `post_id` is set. WordPress validates the registered block's attribute schema. The SDK maps permission, unknown/static block and validation errors into its stable exception categories. Invalid response shapes raise `wordpresssdk.response.invalid`.

The installed Composer consumer uses a deterministic dynamic block registered only in disposable WordPress, with nested attributes and Unicode text. It checks live OPTIONS methods, arguments and schema; compares GET and POST output with an independent raw REST client; verifies that markup and nested values survive; and covers lower-role access, unknown/static blocks and invalid attributes on WordPress 7.1.5, 7.0.9 and 6.9.12. Unit tests cover malformed responses and request validation.
