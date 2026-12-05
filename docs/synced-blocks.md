# Synced blocks (JOOWP-161)

`SiteClient::syncedBlocks()` manages WordPress reusable synced patterns (`wp_block` posts) through the REST API. The SDK runs outside WordPress and never connects to its database. The seven operations are collection GET/POST and item GET/POST/PUT/PATCH/DELETE at `/wp/v2/blocks`.

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;

$markup = '<!-- wp:paragraph --><p>Reusable <strong>text</strong></p><!-- /wp:paragraph -->';
$block = $site->syncedBlocks()->create(new ContentWrite(
    title: 'Reusable text', content: $markup, status: 'publish',
));
$read = $site->syncedBlocks()->get($block->id, context: 'edit');
assert($read->content?->raw === $markup);
$site->syncedBlocks()->patch($block->id, new ContentWrite(title: 'Updated title'));
$site->syncedBlocks()->delete($block->id, force: true);
```

The client reuses the typed `ContentWrite`, `ContentRecord`, `ContentDeletion` and `Page<ContentRecord>` contracts documented for [content resources](content-resources.md). It exposes `create`, `get`, `list`, `page`, `update` (POST), `replace` (PUT), `patch` (PATCH) and `delete`. `ContentWrite::additional` passes WordPress fields such as `wp_pattern_category`, `meta`, `template` and dates. The REST contract snapshots list the accepted filters and fields for each supported WordPress version.

WordPress's synced-block controller exposes `title.raw` and `content.raw` in view and edit contexts. It deliberately removes `title.rendered` and `content.rendered` from this response because a synced block is rendered in a parent post or page. `RawRenderedField::rendered` is therefore `null` when WordPress omits it. The SDK preserves the stored Gutenberg markup byte for byte; callers can render a `core/block` reference in a post or page to verify the visitor-facing output. Revision and autosave routes are documented in [synced-block history](synced-block-history.md).

The installed Composer consumer creates a temporary synced block, compares its raw markup with an independent REST read, exercises collection read and all three update aliases, renders its reference in a temporary published post, checks public HTML, then deletes both records. Cleanup attempts both records independently even if verification or one deletion fails, preserving the original error. Permission, validation, missing-record and malformed-response behavior are tested. Docker smoke repeats this on WordPress 7.1.5, 7.0.9 and 6.9.12.
