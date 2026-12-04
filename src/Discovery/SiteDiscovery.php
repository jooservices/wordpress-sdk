<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\WordPressSdk\Dto\PostTypeRoute;
use JOOservices\WordPressSdk\Dto\RestIndex;
use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Dto\RouteCapability;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class SiteDiscovery
{
    public function __construct(private RequestExecutor $executor)
    {
    }

    public function index(): RestIndex
    {
        $data = $this->executor->request('GET', '')->data;
        if (! is_array($data)) {
            throw self::invalid('REST index');
        }
        $namespaces = $data['namespaces'] ?? null;
        $routes = $data['routes'] ?? null;
        if (! is_array($namespaces) || ! is_array($routes)) {
            throw self::invalid('REST index');
        }

        $parsedNamespaces = [];
        foreach ($namespaces as $namespace) {
            if (! is_string($namespace)) {
                throw self::invalid('REST namespaces');
            }
            $parsedNamespaces[] = $namespace;
        }

        $parsedRoutes = [];
        foreach ($routes as $route => $details) {
            if (! is_string($route) || ! is_array($details) || ! isset($details['methods'])) {
                throw self::invalid('REST routes');
            }
            $parsedRoutes[$route] = self::methods($details['methods']);
        }

        return new RestIndex($parsedNamespaces, $parsedRoutes);
    }

    public function postType(string $slug): PostTypeRoute
    {
        if (preg_match('~^[a-z0-9_-]{1,20}$~', $slug) !== 1) {
            throw new WordPressSdkException('Invalid post type key.', sdkCode: 'wordpresssdk.request.invalid');
        }

        $response = $this->executor->request('GET', 'wp/v2/types/' . $slug);
        if (! is_array($response->data)) {
            throw self::invalid('post type');
        }
        $type = PostTypeRoute::fromWordPress($response->data, $slug);
        $capability = $this->inspect($type->route);
        $capability->requireRegistered('GET');

        return $type;
    }

    public function inspect(string $route): RouteCapability
    {
        $requestRoute = str_starts_with($route, '/') ? substr($route, 1) : $route;
        try {
            $response = $this->executor->request('OPTIONS', $requestRoute);
        } catch (WordPressSdkException $error) {
            $status = match ($error->errorCode()) {
                'wordpresssdk.route.unavailable' => 'unavailable',
                'wordpresssdk.auth.forbidden' => 'forbidden',
                'wordpresssdk.auth.unauthorized' => 'unauthorized',
                default => null,
            };
            if ($status === null) {
                throw $error;
            }

            return new RouteCapability($route, $status, [], [], null);
        }

        return $this->fromOptions($route, $response);
    }

    private function fromOptions(string $route, RestResponse $response): RouteCapability
    {
        if ($response->data === []) {
            return new RouteCapability($route, 'unavailable', [], [], null);
        }

        if (! is_array($response->data)) {
            throw self::invalid('REST OPTIONS endpoints');
        }

        $endpoints = $response->data['endpoints'] ?? null;
        if (! is_array($endpoints)) {
            throw self::invalid('REST OPTIONS endpoints');
        }

        $registered = [];
        foreach ($endpoints as $endpoint) {
            if (! is_array($endpoint) || ! isset($endpoint['methods'])) {
                throw self::invalid('REST OPTIONS methods');
            }
            $registered = array_merge($registered, self::methods($endpoint['methods']));
        }
        $registered = array_values(array_unique($registered));

        $allow = $response->header('Allow');
        $allowed = $allow === null ? [] : self::methods(array_map('trim', explode(',', $allow)));
        $schema = $response->data['schema'] ?? null;
        if ($schema !== null && ! is_array($schema)) {
            throw self::invalid('REST OPTIONS schema');
        }

        return new RouteCapability($route, 'available', $registered, $allowed, $schema);
    }

    /** @return list<string> */
    private static function methods(mixed $methods): array
    {
        if (! is_array($methods)) {
            throw self::invalid('REST methods');
        }

        $result = [];
        foreach ($methods as $method) {
            if (! is_string($method) || $method === '') {
                throw self::invalid('REST methods');
            }
            $result[] = strtoupper($method);
        }

        return array_values(array_unique($result));
    }

    private static function invalid(string $part): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid discovery data: ' . $part . '.',
            sdkCode: 'wordpresssdk.discovery.invalid',
        );
    }
}
