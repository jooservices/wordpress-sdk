<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Dto\PostTypeRoute;
use JOOservices\WordPressSdk\Dto\TaxonomyRoute;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\SiteClient;
use JsonException;
use stdClass;

/** Live, per-client discovery. Results are intentionally never cached. */
final readonly class DiscoveryClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function index(): RouteIndex
    {
        $data = self::decode($this->site->request('GET', '')->body);
        return self::rootRoutes($data);
    }

    public function siteIndex(): IndexDocument
    {
        $data = self::decode($this->site->request('GET', '')->body);
        return IndexDocument::fromWordPress(self::objectMap($data), self::rootRoutes($data), null);
    }

    public function namespaceIndex(string $namespace): IndexDocument
    {
        if (preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $namespace) !== 1) {
            throw new WordPressSdkException('Invalid REST namespace.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $data = self::decode($this->site->request('GET', $namespace)->body);
        if (($data->namespace ?? null) !== $namespace || ! ($data->routes ?? null) instanceof stdClass) {
            throw self::invalid();
        }
        $routes = new RouteIndex([$namespace], self::routeMethods($data->routes));
        return IndexDocument::fromWordPress(self::objectMap($data), $routes, $namespace);
    }

    private static function rootRoutes(stdClass $data): RouteIndex
    {
        $namespaces = $data->namespaces ?? null;
        $routes = $data->routes ?? null;
        if (! is_array($namespaces) || ! $routes instanceof stdClass) {
            throw self::invalid();
        }
        $parsedNamespaces = [];
        foreach ($namespaces as $namespace) {
            if (! is_string($namespace)) {
                throw self::invalid();
            }
            $parsedNamespaces[] = $namespace;
        }
        return new RouteIndex(array_values(array_unique($parsedNamespaces)), self::routeMethods($routes));
    }

    /** @return array<string, list<string>> */
    private static function routeMethods(stdClass $routes): array
    {
        $parsedRoutes = [];
        foreach (get_object_vars($routes) as $route => $meta) {
            if (! is_string($route) || ! str_starts_with($route, '/') || ! $meta instanceof stdClass) {
                throw self::invalid();
            }
            $methods = self::methods($meta->methods ?? null);
            $parsedRoutes[$route] = $methods;
        }

        return $parsedRoutes;
    }

    public function options(string $route): RouteOptions
    {
        $body = $this->site->request('OPTIONS', $route)->body;
        try {
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::invalid();
        }
        // WordPress returns HTTP 200 with [] for OPTIONS on an unregistered route.
        if ($data === []) {
            return new RouteOptions($route, [], []);
        }
        if (! $data instanceof stdClass) {
            throw self::invalid();
        }
        $methods = self::methods($data->methods ?? null);
        $schema = $data->schema ?? null;
        if ($schema !== null && ! $schema instanceof stdClass) {
            throw self::invalid();
        }

        return new RouteOptions($route, $methods, $schema === null ? [] : self::objectMap($schema));
    }

    public function postType(string $slug): PostTypeRoute
    {
        if (preg_match('~^[a-z0-9_-]{1,20}$~D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid post type key.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $response = $this->site->read('wp/v2/types/' . $slug);
        if (! is_array($response->data) || array_is_list($response->data)) {
            throw self::invalid();
        }
        $type = PostTypeRoute::fromWordPress($response->data, $slug);
        if (! in_array('GET', $this->options($type->route)->methods, true)) {
            throw new WordPressSdkException(
                'The post type REST collection is unavailable.',
                sdkCode: 'wordpresssdk.route.unavailable',
            );
        }

        return $type;
    }

    public function taxonomy(string $slug): TaxonomyRoute
    {
        $slug = DefinitionFields::routeSlug($slug);
        $route = TaxonomyRoute::fromDefinition($this->site->taxonomies()->get($slug));
        if (! in_array('GET', $this->options($route->route)->methods, true)) {
            throw new WordPressSdkException(
                'The taxonomy REST collection is unavailable.',
                sdkCode: 'wordpresssdk.route.unavailable',
            );
        }
        return $route;
    }

    public function capabilities(): CapabilitySnapshot
    {
        try {
            $data = self::decode($this->site->request('GET', 'wp/v2/users/me', ['context' => 'edit'])->body);
        } catch (WordPressSdkException $error) {
            if ($error->errorCode() === 'wordpresssdk.auth.unauthorized') {
                return new CapabilitySnapshot(null, [], true);
            }
            if ($error->errorCode() === 'wordpresssdk.auth.forbidden') {
                return new CapabilitySnapshot(null, [], false);
            }
            throw $error;
        }
        $id = $data->id ?? null;
        $raw = $data->capabilities ?? null;
        if (! is_int($id) || ! $raw instanceof stdClass) {
            throw self::invalid();
        }
        $capabilities = [];
        foreach (get_object_vars($raw) as $name => $value) {
            if (! is_string($name) || ! is_bool($value)) {
                throw self::invalid();
            }
            $capabilities[$name] = $value;
        }

        return new CapabilitySnapshot($id, $capabilities, true);
    }

    /** A live GET probe; never sends a mutating method. */
    public function probeRead(string $route): AccessStatus
    {
        try {
            $status = $this->site->request('GET', $route)->status;
            return $status >= 200 && $status < 300 ? AccessStatus::Allowed : AccessStatus::Unknown;
        } catch (WordPressSdkException $error) {
            return match ($error->errorCode()) {
                'wordpresssdk.auth.unauthorized', 'wordpresssdk.auth.forbidden' => AccessStatus::Denied,
                'wordpresssdk.route.unavailable', 'wordpresssdk.resource.missing' => AccessStatus::NotFound,
                default => throw $error,
            };
        }
    }

    /** @param mixed $raw
     *  @return list<string>
     */
    private static function methods(mixed $raw): array
    {
        if (! is_array($raw) || ! array_is_list($raw)) {
            throw self::invalid();
        }
        $methods = [];
        foreach ($raw as $method) {
            if (
                ! is_string($method)
                || preg_match('/^[A-Za-z0-9!#$%&\x27*+.^_`|~-]+$/D', $method) !== 1
            ) {
                throw self::invalid();
            }
            $methods[] = $method;
        }

        return array_values(array_unique($methods));
    }

    private static function decode(string $body): stdClass
    {
        try {
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::invalid();
        }
        if (! $data instanceof stdClass) {
            throw self::invalid();
        }

        return $data;
    }

    /** @return array<array-key, mixed> */
    private static function objectMap(stdClass $object): array
    {
        $result = [];
        foreach (get_object_vars($object) as $key => $value) {
            $result[$key] = self::normalize($value);
        }

        return $result;
    }

    private static function normalize(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return self::objectMap($value);
        }
        if (is_array($value)) {
            return array_map(self::normalize(...), $value);
        }

        return $value;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress discovery response.',
            sdkCode: 'wordpresssdk.discovery.invalid',
        );
    }
}
