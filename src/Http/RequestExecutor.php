<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final readonly class RequestExecutor
{
    public function __construct(
        private string $restRoot,
        private ClientInterface $http,
        private Psr17Factory $factory = new Psr17Factory(),
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<array-key, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): RestResponse
    {
        self::assertRoute($route);

        $request = $this->newRequest($method, $route, $query);
        if ($body !== null) {
            try {
                $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (JsonException $error) {
                throw new WordPressSdkException(
                    'Request body is not valid JSON.',
                    previous: $error,
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }

            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody($this->factory->createStream($json));
        }

        return $this->send($request, $route);
    }

    /** @param array<string, mixed> $query
     *  @param array<string, string> $headers
     */
    public function requestStream(
        string $method,
        string $route,
        StreamInterface $body,
        array $headers,
        array $query = [],
    ): RestResponse {
        self::assertRoute($route);
        $request = $this->newRequest($method, $route, $query)->withBody($body);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->send($request, $route);
    }

    private static function assertRoute(string $route): void
    {
        if (
            $route !== '' && (
                ! preg_match('~^[a-zA-Z0-9_./-]+$~', $route)
                || str_contains($route, '..') || str_starts_with($route, '/')
            )
        ) {
            throw new WordPressSdkException('Invalid REST route.', sdkCode: 'wordpresssdk.route.invalid');
        }
    }

    /** @param array<string, mixed> $query */
    private function newRequest(string $method, string $route, array $query): RequestInterface
    {
        return $this->factory->createRequest(strtoupper($method), $this->uri($route, $query))
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Correlation-ID', bin2hex(random_bytes(16)));
    }

    private function send(RequestInterface $request, string $route): RestResponse
    {
        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface) {
            throw (new WordPressSdkException(
                'WordPress request failed.',
                sdkCode: 'wordpresssdk.transport.failed',
            ))
                ->withContext(['route' => $route, 'request_id' => $request->getHeaderLine('X-Correlation-ID')]);
        }

        return $this->decode($response, $route, $request->getHeaderLine('X-Correlation-ID'));
    }

    /** @param array<string, mixed> $query */
    private function uri(string $route, array $query): string
    {
        $uri = $this->restRoot . $route;
        if ($query === []) {
            return $uri;
        }
        foreach ($query as $value) {
            self::assertQueryValue($value);
        }

        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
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

        if ($value !== null && ! is_scalar($value)) {
            throw new WordPressSdkException('Invalid REST query value.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if (is_float($value) && ! is_finite($value)) {
            throw new WordPressSdkException('Invalid REST query value.', sdkCode: 'wordpresssdk.request.invalid');
        }
    }

    private function decode(ResponseInterface $response, string $route, string $requestId): RestResponse
    {
        $raw = (string) $response->getBody();
        if ($response->getStatusCode() >= 400) {
            try {
                $errorBody = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $errorBody = null;
            }

            $wpCode = is_array($errorBody) && is_string($errorBody['code'] ?? null)
                ? $errorBody['code'] : null;
            $category = match (true) {
                $response->getStatusCode() === 413
                    || $wpCode === 'rest_upload_file_too_big' => 'wordpresssdk.upload.toolarge',
                $wpCode === 'rest_upload_image_type_not_supported' => 'wordpresssdk.upload.unsupported',
                $wpCode === 'rest_upload_sideload_error' => 'wordpresssdk.upload.rejected',
                in_array($wpCode, ['rest_upload_limited_space', 'rest_upload_user_quota_exceeded'], true)
                    => 'wordpresssdk.upload.quota',
                $wpCode === 'rest_trash_not_supported' => 'wordpresssdk.resource.trashunsupported',
                in_array($response->getStatusCode(), [400, 422], true) => 'wordpresssdk.validation.failed',
                $response->getStatusCode() === 401 => 'wordpresssdk.auth.unauthorized',
                $response->getStatusCode() === 403 => 'wordpresssdk.auth.forbidden',
                $response->getStatusCode() === 404 && $wpCode === 'rest_no_route' => 'wordpresssdk.route.unavailable',
                $response->getStatusCode() === 404 => 'wordpresssdk.resource.missing',
                $response->getStatusCode() === 429 => 'wordpresssdk.rate.limited',
                $response->getStatusCode() >= 500 => 'wordpresssdk.server.failed',
                default => 'wordpresssdk.api.failed',
            };

            throw (new WordPressSdkException(
                'WordPress rejected the request.',
                $response->getStatusCode(),
                sdkCode: $category,
            ))->withContext([
                'route' => $route,
                'status' => $response->getStatusCode(),
                'wp_code' => $wpCode,
                'request_id' => $requestId,
            ]);
        }

        try {
            $decoded = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw (new WordPressSdkException(
                'WordPress returned invalid JSON.',
                previous: $error,
                sdkCode: 'wordpresssdk.response.invalid',
            ))
                ->withContext([
                    'route' => $route,
                    'status' => $response->getStatusCode(),
                    'request_id' => $requestId,
                ]);
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values($values);
        }

        return new RestResponse($response->getStatusCode(), $decoded, $headers);
    }
}
