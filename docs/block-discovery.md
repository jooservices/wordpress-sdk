# Block patterns and directories

JOOWP-159 implements four stock WordPress Core REST reads for block pattern categories, registered patterns, the WordPress.org pattern directory and the installable block directory. These are reads through the WordPress site; the SDK does not query its database or call WordPress.org directly.

```php
$categories = $site->blockPatterns()->categories();
$registered = $site->blockPatterns()->registered();
$remotePatterns = $site->blockPatterns()->directory(['search' => 'hero', 'per_page' => 10]);
$installableBlocks = $site->blockDirectory()->search('card', ['page' => 1, 'per_page' => 10]);
```

The results are lists of `BlockPatternCategoryRecord`, `RegisteredBlockPatternRecord`, `DirectoryBlockPatternRecord` and `BlockDirectoryRecord` respectively. Every stock schema field has a typed property. Fields omitted by a sparse projection are `null`, and unknown registered fields remain in `additional`. Pattern `content` remains the exact WordPress REST block markup string; the SDK does not parse, render or reserialize it. Malformed collection or field data raises `wordpresssdk.response.invalid`.

The two registered-pattern routes advertise no route-specific query arguments. The pattern directory advertises `category`, `context`, `keyword`, `offset`, `order`, `orderby`, `page`, `per_page`, `search` and `slug`. The block directory advertises `context`, `page`, `per_page` and a required nonempty `term`; `search()` takes that term separately. WordPress validates query values and permissions. A user who may edit posts (or an enabled custom post type) can read registered and directory patterns. Block-directory search requires both `install_plugins` and `activate_plugins`. WordPress.org availability can affect the two directory routes; an upstream failure is exposed through the SDK's stable server-error category.

The installed Composer consumer checks all four live OPTIONS schemas and argument lists, compares SDK output with independent raw REST, verifies a registered pattern and category, ensures formatted block markup survives, exercises empty/error and lower-role cases, and runs on disposable WordPress 7.1.5, 7.0.9 and 6.9.12. Its WordPress fixture pins external directory responses, so tests exercise the real Core controllers without depending on live WordPress.org search results.
