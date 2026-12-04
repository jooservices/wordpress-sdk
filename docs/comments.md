# Comments (JOOWP-18)

The standalone SDK uses stock WordPress REST endpoints for comments. WordPress enforces permissions, moderation rules and available fields; the SDK does not access the database.

```php
use JOOservices\WordPressSdk\Dto\CommentWrite;

$comment = $site->comments()->create(new CommentWrite(
    content: ['raw' => 'Thanks for the <strong>article</strong>.'],
    post: 42,
));
$stored = $site->comments()->get($comment->id, context: 'edit');
$site->comments()->patch($comment->id, new CommentWrite(content: 'Updated text'));
$site->comments()->delete($comment->id, force: true);
```

| SDK method | Stock REST operation | Return |
| --- | --- | --- |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/comments` | `Page<CommentRecord>` |
| `create(CommentWrite)` | `POST /wp/v2/comments` | `CommentRecord` |
| `get(id, context, password, fields)` | `GET /wp/v2/comments/{id}` | `CommentRecord` |
| `update(id, CommentWrite)` | `POST /wp/v2/comments/{id}` | `CommentRecord` |
| `replace(id, CommentWrite)` | `PUT /wp/v2/comments/{id}` | `CommentRecord` |
| `patch(id, CommentWrite)` | `PATCH /wp/v2/comments/{id}` | `CommentRecord` |
| `delete(id, force, password)` | `DELETE /wp/v2/comments/{id}` | `CommentDeletion` |

`CommentWrite` has named content, post, parent, author and status fields. `additional` forwards WordPress version-specific write arguments and rejects duplicates of named fields. Text may be a string or `['raw' => string]`. `CommentRecord` types the identity, relationships, author name, status, type, link and content, retaining other response fields in `additional`. Sparse `_fields` projections keep the ID. `CommentDeletion` distinguishes Trash from permanent deletion and carries the returned record. `list()` makes one request and accepts WordPress collection filters; `page()` uses the shared paginator. WordPress errors use the shared SDK categories and safe route, status and correlation context described in [response and pagination](response-pagination.md).

Comment visibility and moderation remain WordPress decisions. `status: 'approve'` makes an administrator-created comment public; `status: 'hold'` keeps it out of public reads. Anonymous users can read approved comments on published posts but cannot edit them. A site requiring author name and email may reject a request that supplies only one of those fields, even when the caller is logged in. Only registered comment metadata is exposed through REST; sending an empty `meta` object does not create a metadata field. The consumer checks the advertised argument names against live `OPTIONS` on each supported release, then checks collection filters and create fields against an independent REST readback.

The installed Composer consumer creates a formatted comment and reply, checks them through independent REST, exercises collection/item reads and all three update methods, verifies permission and missing-resource errors, and removes both records. The WordPress CI matrix runs this flow on the latest release and two preceding major releases.
