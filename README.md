# JOOservices WordPress SDK

Standalone PHP 8.5+ package for applications that talk to WordPress through its externally callable APIs. It does not load WordPress or connect to its database. The project is developed under [JOOWP-1](https://jooservices.atlassian.net/browse/JOOWP-1) and is licensed under MIT.

This SDK is independent of the separate JOOservices WordPress Core framework project. References to WordPress built-in REST routes mean APIs shipped by WordPress itself.

The current foundation exposes a REST site client, application password authentication, a generic JSON request method, REST index and route discovery, response and pagination DTOs, and categorized exceptions. Resource-specific REST APIs, the WordPress Abilities API and XML-RPC are still being developed. Do not treat this foundation as a complete WordPress API implementation.

```bash
composer require jooservices/wordpress-sdk
```

```php
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\SiteClient;

$site = new SiteConfig('https://example.com');
$client = SiteClient::withApplicationPassword($site, $username, $applicationPassword);
$posts = $client->request('GET', 'wp/v2/posts', ['per_page' => 10]);
foreach ($posts->data as $post) {
    echo $post['title']['rendered'] . PHP_EOL;
}

$index = $client->discovery()->index();
$postsRoute = $client->discovery()->inspect('wp/v2/posts');
if ($index->hasRoute('/wp/v2/posts') && $postsRoute->allows('GET')) {
    // This identity can read the posts route on this installation.
}
```

The application-password factory discovers the site's REST root, including plain-permalink `?rest_route=/` installations. Use HTTPS for real sites. `allowHttp: true` exists for disposable local tests only. Store application passwords outside source control. WordPress permissions and installed plugins determine which routes are available.

## Documentation

- [Business scope](docs/business.md)
- [Consumer guide](docs/consumer-guide.md)
- [Architecture](docs/architecture.md)
- [Contributing](docs/contributing.md)
- [Testing](docs/testing.md)
- [WordPress API audit](docs/api-audit.md)
- [REST contract manifest](docs/rest-contracts.md)
- [Compatibility decision](docs/decisions/0001-compatibility.md)
- [CI/CD and merge gate](docs/ci-cd.md)

The [delivery plan](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24805448/SDK+Delivery+Plan+and+Decisions) tracks the planned phases. The documentation here describes implemented behavior unless explicitly marked as planned.
The [external API scope contract](https://jooservices.atlassian.net/wiki/spaces/JOOWP/pages/24871163/SDK+External+API+Scope+and+Delivery+Contract) defines the 100% WordPress operation release gate and linked developer tickets.
