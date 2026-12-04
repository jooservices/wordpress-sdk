<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\CredentialProvider;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

final readonly class RequestExecutor
{
    public function __construct(
        private SiteConfig $config,
        private ClientInterface $http,
        private Psr17Factory $factory = new Psr17Factory(),
        private ?CredentialProvider $credentials = null,
    ) {
    }

    /** @param array<string, mixed> $query
     *  @param array<string, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): HttpResult
    {
        $method = strtoupper($method);
        if (! in_array($method, ['GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new WordPressSdkException('Unsupported HTTP method.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if (
            $route !== '' && (preg_match('~^[a-zA-Z0-9_./-]+$~', $route) !== 1
            || str_contains($route, '..') || str_starts_with($route, '/'))
        ) {
            throw new WordPressSdkException('Invalid REST route.', sdkCode: 'wordpresssdk.route.invalid');
        }
        foreach ($query as $value) {
            self::assertQueryValue($value);
        }
        $uri = $this->config->restRoot . $route;
        if ($query !== []) {
            $uri .= (str_contains($uri, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $requestId = bin2hex(random_bytes(16));
        $request = $this->factory->createRequest($method, $uri)
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Correlation-ID', $requestId);
        if ($this->credentials !== null) {
            $authorization = $this->credentials->authorizationHeader();
            if ($authorization === '' || preg_match('/[\x00-\x1F\x7F]/', $authorization) === 1) {
                throw new WordPressSdkException('Invalid authorization value.', sdkCode: 'wordpresssdk.auth.invalid');
            }
            $request = $request->withHeader('Authorization', $authorization);
        }
        if ($body !== null) {
            try {
                $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (JsonException) {
                throw new WordPressSdkException(
                    'Request body is not valid JSON.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody($this->factory->createStream($json));
        }

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface) {
            throw (new WordPressSdkException('WordPress request failed.', sdkCode: 'wordpresssdk.transport.failed'))
                ->withContext(['route' => $route, 'request_id' => $requestId]);
        }
        if ($response->getStatusCode() >= 400) {
            $status = $response->getStatusCode();
            $wpCode = null;
            try {
                $error = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
                if (is_array($error) && is_string($error['code'] ?? null)) {
                    $wpCode = $error['code'];
                }
            } catch (JsonException) {
                // A non-JSON error body never enters public exception context.
            }
            $sdkCode = match (true) {
                in_array($status, [400, 422], true) => 'wordpresssdk.validation.failed',
                $status === 401 => 'wordpresssdk.auth.unauthorized',
                $status === 403 => 'wordpresssdk.auth.forbidden',
                $status === 404 && $wpCode === 'rest_no_route' => 'wordpresssdk.route.unavailable',
                $status === 404 => 'wordpresssdk.resource.missing',
                $status === 429 => 'wordpresssdk.rate.limited',
                $status >= 500 => 'wordpresssdk.server.failed',
                default => 'wordpresssdk.http.failed',
            };
            throw (new WordPressSdkException(
                'WordPress rejected the request.',
                $status,
                sdkCode: $sdkCode,
            ))->withContext(['route' => $route, 'status' => $status, 'request_id' => $requestId]);
        }
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values($values);
        }

        return new HttpResult($response->getStatusCode(), (string) $response->getBody(), $headers, $requestId);
    }

    private static function assertQueryValue(mixed $value, int $depth = 0): void
    {
        if ($depth > 32) {
            throw new WordPressSdkException('REST query nesting is too deep.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if (is_array($value)) {
            foreach ($value as $nested) {
                self::assertQueryValue($nested, $depth + 1);
            }
            return;
        }
        if (($value !== null && ! is_scalar($value)) || (is_float($value) && ! is_finite($value))) {
            throw new WordPressSdkException('Invalid REST query value.', sdkCode: 'wordpresssdk.request.invalid');
        }
    }
}
