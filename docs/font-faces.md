# Font-face REST resource

`$site->fontFaces($familyId)` manages font faces below an existing WordPress Font Library family through the stock REST API. The standalone SDK does not access WordPress files or its database directly.

```php
use JOOservices\WordPressSdk\Dto\FontFaceWrite;

$faces = $site->fontFaces($family->id);
$fromUrl = $faces->create(new FontFaceWrite([
    'fontFamily' => 'Example Sans',
    'fontStyle' => 'normal',
    'fontWeight' => '400',
    'src' => 'https://example.com/font.woff2',
]));
$page = $faces->list(['context' => 'edit', 'per_page' => 10]);
$saved = $faces->get($fromUrl->id, 'edit');
$faces->delete($fromUrl->id);
```

To upload a local font, provide its bytes or a PSR-7 stream. The SDK validates the filename, extension, MIME type and optional byte limit, then sends a multipart request with the `font_face_settings` JSON string and the file reference WordPress expects. Supported pairs are `.ttf`/`font/ttf`, `.otf`/`font/otf`, `.woff`/`font/woff`, and `.woff2`/`font/woff2`.

```php
$fontBytes = file_get_contents('/path/to/font.ttf');
$uploaded = $faces->uploadBytes(
    $fontBytes,
    'font.ttf',
    'font/ttf',
    FontFaceWrite::forUpload(['fontFamily' => 'Example Sans', 'fontWeight' => '500']),
    maxBytes: 2_000_000,
);
```

`FontFaceRecord` exposes `id`, `parent`, `settings`, `themeJsonVersion` and the original WordPress fields in `data`. `FontFaceDeletion` exposes the `deleted` flag and previous record. List filters are forwarded; sparse projections retain `id` and `parent`. A URL source must pass WordPress's own URL validation. WordPress does not expose a font-face update route: create and force-delete are the stock write operations.

The installed Composer consumer creates a family, creates URL and uploaded-file faces, independently reads both over REST, checks list/projection, 401/403/404 behavior, then deletes the faces and family. It runs against disposable WordPress 7.1.5, 7.0.9 and 6.9.12.
