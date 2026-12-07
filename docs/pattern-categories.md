# Pattern-category REST resource

WordPress registers block pattern categories as the `wp_pattern_category` taxonomy. External PHP projects can use the SDK's existing typed taxonomy client without constructing REST requests:

```php
use JOOservices\WordPressSdk\Dto\TermWrite;

$patterns = $site->taxonomy('wp_pattern_category');
$created = $patterns->create(new TermWrite(name: 'Brand Patterns', slug: 'brand-patterns'));
$page = $patterns->list(['include' => [$created->id], 'per_page' => 1]);
$saved = $patterns->get($created->id, 'edit');
$updated = $patterns->update($created->id, new TermWrite(description: 'Reusable brand layouts'));
$replaced = $patterns->replace($created->id, new TermWrite(description: 'Updated layouts'));
$patched = $patterns->patch($created->id, new TermWrite(description: 'Final layouts'));
$deleted = $patterns->delete($created->id);
```

`taxonomy()` discovers the registered REST base from WordPress. The returned `TaxonomyTermsClient` uses typed `TermWrite`, `TermRecord`, `TermDeletion` and `Page` contracts. Pattern categories are not hierarchical, so the client rejects a `parent` field. Sparse reads preserve the term ID. WordPress controls permissions and validation; the SDK maps the resulting HTTP errors to its standard exception categories.

The installed Composer consumer verifies all seven stock route/method identities—collection GET/POST and item GET/POST/PUT/PATCH/DELETE—against live OPTIONS and independent REST on WordPress 7.1.5, 7.0.9 and 6.9.12. It creates a temporary term, reads each write back, checks permissions and removes the term. This resource is part of WordPress Core's REST surface; it does not require a plugin or JOOservices Core.
