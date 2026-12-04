# Media attachments (JOOWP-17)

The standalone SDK uses WordPress REST to create, inspect, change and remove attachments. It does not read the WordPress database or filesystem. A caller needs a WordPress account allowed to upload files; WordPress still decides which MIME types, sizes, fields, post parents and image edits are permitted.

```php
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteClient('https://example.com', credentials: $credentials);
$image = file_get_contents('photo.png');
if ($image === false) {
    throw new RuntimeException('Cannot read photo.png');
}
$created = $site->media()->uploads()->uploadBytes(
    $image,
    'photo.png',
    'image/png',
    new MediaWrite(altText: 'Photo of the team', post: 42),
);
$stored = $site->media()->get($created->id, context: 'edit');
$site->media()->delete($created->id);
```

`uploadStream()` accepts a PSR-7 stream and copies from its current position into an owned seekable temporary stream. It restores the caller's cursor if seekable. The temporary stream spills beyond 2 MiB to disk. `uploadBytes()` wraps a string as a stream. Both accept `multipart: true` when multipart transfer is needed and `maxBytes` for a local size ceiling. They reject empty streams, invalid filenames/MIME strings, premature empty reads and oversized bodies before transport. The SDK restricts supplied upload headers and never puts credentials in a URL.

| SDK method | Stock REST route/method | Return |
| --- | --- | --- |
| `uploads()->uploadBytes()` / `uploadStream()` | `POST /wp/v2/media` | `MediaRecord` |
| `uploads()->createFromUrl()` | `POST /wp/v2/media` | `MediaRecord` |
| `list(filters)` / `page(filters, number)` | `GET /wp/v2/media` | `Page<MediaRecord>` |
| `get(id, context, fields)` | `GET /wp/v2/media/{id}` | `MediaRecord` |
| `update(id, MediaWrite)` | `POST /wp/v2/media/{id}` | `MediaRecord` |
| `replace(id, MediaWrite)` | `PUT /wp/v2/media/{id}` | `MediaRecord` |
| `patch(id, MediaWrite)` | `PATCH /wp/v2/media/{id}` | `MediaRecord` |
| `edit(id, edits)` | `POST /wp/v2/media/{id}/edit` | `MediaRecord` |
| `postProcess(id)` | `POST /wp/v2/media/{id}/post-process` | `MediaRecord` |
| `delete(id, force)` | `DELETE /wp/v2/media/{id}` | `MediaDeletion` |

`MediaWrite` has named alt text, parent post ID, title, caption and description. `additional` forwards version-specific WordPress fields; a duplicate named field fails locally. Text fields may be strings or one-key `['raw' => '...']` objects. The SDK serializes a raw title object as its string value so empty and `0` titles are honored by WordPress. `MediaRecord` types identity, source URL, MIME/media type, status, alt text, post parent and rendered text, while preserving unrecognized response fields in `additional`. `MediaDeletion::record` contains the previous record after permanent deletion or the trashed record after Trash; `permanent` distinguishes the result. A sparse `_fields` projection keeps `id` so it can still be represented as a record.

WordPress 7.1.5 advertises URL sideload through the `url` argument to collection `POST`; 7.0.9 and 6.9.12 do not advertise it. `createFromUrl()` validates the source URL locally. WordPress then fetches the remote asset under its own HTTP and host policy. Core's sideload path applies `post` but does not apply the other metadata supplied on creation, so the SDK follows with an item update when `MediaWrite` is supplied. These are two requests, not an atomic transaction. If the update fails, `WordPressSdkException::context()` includes `attachment_id` for cleanup or recovery. The test fixture only allows its own container hostname for the disposable site's URL fetch; production site policies remain WordPress's responsibility.

`list()` makes one REST request and accepts native `page` or `offset`; `page()` uses the shared paginator. Collection filters, edit arguments, image modifiers and update fields are forwarded to WordPress and checked against live `OPTIONS` in the installed Composer consumer. WordPress may return permission, validation, unsupported file, size, quota, edit or missing-resource errors; the shared exception categories and WordPress code/context are documented in [response and pagination](response-pagination.md). Image edits can produce a new attachment ID; callers must track the returned record and remove both source and derivative when appropriate. WordPress normally disables Media Trash and rejects `force: false`; when a site enables it, the SDK accepts the trashed-record response and reports `permanent: false`.

`make smoke` installs this package into a separate Composer consumer, uploads binary and multipart images, verifies source bytes through public HTTP and metadata through independent REST, tests all advertised create/update/list/edit arguments and supported image modifiers, permission and invalid-file cases, then deletes created resources. The CI WordPress matrix runs 7.1.5, 7.0.9 and 6.9.12. These checks cover the nine stock REST route/method identities for media; XML-RPC media operations are tracked separately in the operation ledger.
