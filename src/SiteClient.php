<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\Client\Resilience\RetryConfig;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Discovery\DiscoveryClient;
use JOOservices\WordPressSdk\Http\NoRedirectClientInterface;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Http\RestRootLocator;
use JOOservices\WordPressSdk\Security\CredentialProvider;
use JOOservices\WordPressSdk\Pagination\Paginator;
use JOOservices\WordPressSdk\Resource\PagesClient;
use JOOservices\WordPressSdk\Resource\PostsClient;
use JOOservices\WordPressSdk\Resource\PostTypeClient;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\StreamInterface;
use JOOservices\WordPressSdk\Resource\MediaClient;
use JOOservices\WordPressSdk\Resource\CommentsClient;
use JOOservices\WordPressSdk\Resource\CategoriesClient;
use JOOservices\WordPressSdk\Resource\TagsClient;
use JOOservices\WordPressSdk\Resource\TaxonomiesClient;
use JOOservices\WordPressSdk\Resource\PostTypesClient;
use JOOservices\WordPressSdk\Resource\StatusesClient;
use JOOservices\WordPressSdk\Resource\TaxonomyTermsClient;
use JOOservices\WordPressSdk\Resource\UsersClient;
use JOOservices\WordPressSdk\Resource\ApplicationPasswordsClient;
use JOOservices\WordPressSdk\Resource\SearchClient;
use JOOservices\WordPressSdk\Resource\SettingsClient;
use JOOservices\WordPressSdk\Resource\PluginsClient;
use JOOservices\WordPressSdk\Resource\ThemesClient;
use JOOservices\WordPressSdk\Resource\ThemeStylesClient;
use JOOservices\WordPressSdk\Resource\TemplatesClient;
use JOOservices\WordPressSdk\Resource\TemplateWritesClient;
use JOOservices\WordPressSdk\Resource\BlockTypesClient;
use JOOservices\WordPressSdk\Resource\BlockPatternsClient;
use JOOservices\WordPressSdk\Resource\BlockDirectoryClient;
use JOOservices\WordPressSdk\Resource\BlockRendererClient;
use JOOservices\WordPressSdk\Resource\SyncedBlocksClient;
use JOOservices\WordPressSdk\Resource\MenusClient;
use JOOservices\WordPressSdk\Resource\MenuItemsClient;
use JOOservices\WordPressSdk\Resource\MenuLocationsClient;
use JOOservices\WordPressSdk\Resource\OEmbedClient;
use JOOservices\WordPressSdk\Resource\AbilitiesClient;
use JOOservices\WordPressSdk\Resource\FontCollectionsClient;
use JOOservices\WordPressSdk\Resource\NavigationsClient;
use JOOservices\WordPressSdk\Resource\SiteHealthClient;
use JOOservices\WordPressSdk\Resource\WidgetTypesClient;
use JOOservices\WordPressSdk\Resource\WidgetsClient;
use JOOservices\WordPressSdk\Resource\SidebarsClient;
use JOOservices\WordPressSdk\Resource\IconCollectionsClient;
use JOOservices\WordPressSdk\Resource\IconsClient;
use JOOservices\WordPressSdk\Resource\FontFamiliesClient;
use JOOservices\WordPressSdk\Resource\FontFacesClient;
use JOOservices\WordPressSdk\Resource\UrlDetailsClient;

final readonly class SiteClient
{
    public string $siteUrl;

    private RequestExecutor $executor;

    public function __construct(
        string|SiteConfig $site,
        ?ClientInterface $http = null,
        ?CredentialProvider $credentials = null,
    ) {
        if ($credentials !== null && $http !== null && ! $http instanceof NoRedirectClientInterface) {
            throw new InvalidArgumentException(
                'Authenticated requests require a PSR-18 client with redirects disabled.',
            );
        }
        $config = is_string($site) ? new SiteConfig($site) : $site;
        $this->siteUrl = $config->siteUrl;
        $this->executor = new RequestExecutor($config, $http ?? self::defaultHttp($config), credentials: $credentials);
    }

    public static function withDiscovery(
        SiteConfig $config,
        ClientInterface $http,
        ?CredentialProvider $credentials = null,
    ): self {
        $root = (new RestRootLocator($http))->locate($config->siteUrl);

        return new self($config->withDiscoveredRestRoot($root), $http, $credentials);
    }

    /** @param array<string, mixed> $query
     *  @param array<string, mixed>|null $body
     */
    public function request(
        string $method,
        string $route,
        array $query = [],
        #[\SensitiveParameter] ?array $body = null,
    ): HttpResult {
        return $this->executor->request($method, $route, $query, $body);
    }

    /** @param array<string, mixed> $query */
    public function read(string $route, array $query = []): ApiResponse
    {
        return ApiResponse::fromHttpResult($this->request('GET', $route, $query));
    }

    /** @param array<string, mixed> $filters */
    public function paginate(string $route, array $filters = []): Paginator
    {
        return new Paginator($this, $route, $filters);
    }

    public function comments(): CommentsClient
    {
        return new CommentsClient($this);
    }

    public function search(): SearchClient
    {
        return new SearchClient($this);
    }

    public function settings(): SettingsClient
    {
        return new SettingsClient($this);
    }

    public function plugins(): PluginsClient
    {
        return new PluginsClient($this);
    }

    public function themes(): ThemesClient
    {
        return new ThemesClient($this);
    }

    public function themeStyles(): ThemeStylesClient
    {
        return new ThemeStylesClient($this);
    }

    public function templates(): TemplatesClient
    {
        return new TemplatesClient($this);
    }

    public function templateParts(): TemplatesClient
    {
        return new TemplatesClient($this, parts: true);
    }

    public function templateWrites(): TemplateWritesClient
    {
        return new TemplateWritesClient($this);
    }

    public function templatePartWrites(): TemplateWritesClient
    {
        return new TemplateWritesClient($this, parts: true);
    }

    public function urlDetails(): UrlDetailsClient
    {
        return new UrlDetailsClient($this);
    }

    public function blockTypes(): BlockTypesClient
    {
        return new BlockTypesClient($this);
    }

    public function blockPatterns(): BlockPatternsClient
    {
        return new BlockPatternsClient($this);
    }

    public function blockDirectory(): BlockDirectoryClient
    {
        return new BlockDirectoryClient($this);
    }

    public function blockRenderer(): BlockRendererClient
    {
        return new BlockRendererClient($this);
    }

    public function syncedBlocks(): SyncedBlocksClient
    {
        return new SyncedBlocksClient($this);
    }

    public function menus(): MenusClient
    {
        return new MenusClient($this);
    }

    public function menuItems(): MenuItemsClient
    {
        return new MenuItemsClient($this);
    }

    public function menuLocations(): MenuLocationsClient
    {
        return new MenuLocationsClient($this);
    }

    public function oEmbed(): OEmbedClient
    {
        return new OEmbedClient($this);
    }

    public function abilities(): AbilitiesClient
    {
        return new AbilitiesClient($this);
    }

    public function fontCollections(): FontCollectionsClient
    {
        return new FontCollectionsClient($this);
    }

    public function iconCollections(): IconCollectionsClient
    {
        return new IconCollectionsClient($this);
    }

    public function fontFamilies(): FontFamiliesClient
    {
        return new FontFamiliesClient($this);
    }

    public function fontFaces(int $familyId): FontFacesClient
    {
        return new FontFacesClient($this, $familyId);
    }

    public function icons(): IconsClient
    {
        return new IconsClient($this);
    }

    public function siteHealth(): SiteHealthClient
    {
        return new SiteHealthClient($this);
    }

    public function widgetTypes(): WidgetTypesClient
    {
        return new WidgetTypesClient($this);
    }

    public function widgets(): WidgetsClient
    {
        return new WidgetsClient($this);
    }

    public function sidebars(): SidebarsClient
    {
        return new SidebarsClient($this);
    }

    public function users(): UsersClient
    {
        return new UsersClient($this);
    }

    public function applicationPasswords(int|string $user = 'me'): ApplicationPasswordsClient
    {
        return new ApplicationPasswordsClient($this, $user);
    }

    public function categories(): CategoriesClient
    {
        return new CategoriesClient($this);
    }

    public function tags(): TagsClient
    {
        return new TagsClient($this);
    }

    public function taxonomies(): TaxonomiesClient
    {
        return new TaxonomiesClient($this);
    }

    public function postTypes(): PostTypesClient
    {
        return new PostTypesClient($this);
    }

    public function statuses(): StatusesClient
    {
        return new StatusesClient($this);
    }

    public function media(): MediaClient
    {
        return new MediaClient($this);
    }

    /** @param array<string, string> $headers
     *  @param array<string, mixed> $query
     */
    public function requestStream(
        string $method,
        string $route,
        StreamInterface $body,
        array $headers,
        array $query = [],
    ): HttpResult {
        return $this->executor->requestStream($method, $route, $body, $headers, $query);
    }

    public function posts(): PostsClient
    {
        return new PostsClient($this);
    }

    public function pages(): PagesClient
    {
        return new PagesClient($this);
    }

    public function navigations(): NavigationsClient
    {
        return new NavigationsClient($this);
    }

    public function postType(string $slug): PostTypeClient
    {
        return new PostTypeClient($this, $this->discovery()->postType($slug));
    }

    public function taxonomy(string $slug): TaxonomyTermsClient
    {
        $route = $this->discovery()->taxonomy($slug);
        return new TaxonomyTermsClient($this, $route->route, $route->slug, $route->hierarchical);
    }

    public function discovery(): DiscoveryClient
    {
        return new DiscoveryClient($this);
    }

    private static function defaultHttp(SiteConfig $config): ClientInterface
    {
        $builder = (new ClientBuilder())
            ->withCurlTransport()
            ->withTimeout($config->timeoutSeconds)
            ->withConnectTimeout($config->connectTimeout)
            ->withRedirects(false);
        if ($config->retryAttempts > 1) {
            $builder = $builder->withRetry(new RetryConfig(
                maxAttempts: $config->retryAttempts,
                methods: ['GET', 'HEAD', 'OPTIONS'],
            ));
        }

        return $builder->build();
    }
}
