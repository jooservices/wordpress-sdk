# Synced-block history (JOOWP-162)

Reusable synced blocks expose revision and autosave history through six WordPress REST operations. The SDK reuses the typed history clients already used for posts, pages and custom types. It runs outside WordPress and uses only its REST API.

```php
use JOOservices\WordPressSdk\Dto\ContentWrite;

$blocks = $site->syncedBlocks();
$revisions = $blocks->revisions($blockId);
$history = $revisions->list(['context' => 'edit']);
$saved = $revisions->get($history->items[0]->id, 'edit');
$autosaves = $blocks->autosaves($blockId);
$draft = $autosaves->create(new ContentWrite(content: $rawGutenbergMarkup));
$readBack = $autosaves->get($draft->id, 'edit');
```

`revisions(parentId)` provides `list(filters)`, `get(id, context)` and `delete(id)`. `autosaves(parentId)` provides `list(filters)`, `get(id, context)` and `create(ContentWrite)`. Both reads return typed `RevisionRecord` values and `Page<RevisionRecord>` for collections; deletion returns `RevisionDeletion`. `content.raw` retains the serialized Gutenberg markup; fields omitted by a sparse response stay null and registered extra fields remain in `additional`. The clients check the route's live OPTIONS methods and preserve distinct unavailable, permission, validation and malformed-response error categories.

An item read validates the returned ID as well as the parent. WordPress can return an existing autosave for a different ID in the URL; the SDK converts that mismatch to `wordpresssdk.resource.missing` so the caller never receives a different history item silently.

WordPress decides whether a user may delete a revision. The disposable test fixture grants a narrow capability only for revisions whose parent has type `wp_block`; it does not change SDK code or production WordPress. The installed Composer consumer tests the six operations against WordPress 7.1.5, 7.0.9 and 6.9.12, compares raw markup with independent REST, verifies that an autosave does not overwrite the parent block, checks lower-role and invalid/missing cases, then cleans up temporary records. Synced-block base CRUD is documented separately in [synced blocks](synced-blocks.md).
