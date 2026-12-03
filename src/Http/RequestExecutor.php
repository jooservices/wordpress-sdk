<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class RequestExecutor
{
    public function __construct(
        private string $restRoot,
        private ClientInterface $http,
        private Psr17Factory $factory = new Psr17Factory(),
    ) {
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<array-key, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): RestResponse
    {
        if (
            $route !== '' && (
                ! preg_match('~^[a-zA-Z0-9_./-]+$~', $route)
                || str_contains($route, '..') || str_starts_with($route, '/')
            )
        ) {
            throw new WordPressSdkException('Invalid REST route.', sdkCode: 'wordpresssdk.route.invalid');
        }

        $uri = $this->restRoot . $route;
        if ($query !== []) {
            $uri .= (str_contains($uri, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->factory->createRequest(strtoupper($method), $uri)
            ->withHeader('Accept', 'application/json');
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

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $error) {
            throw (new WordPressSdkException(
                'WordPress request failed.',
                previous: $error,
                sdkCode: 'wordpresssdk.transport.failed',
            ))
                ->withContext(['route' => $route]);
        }

        return $this->decode($response, $route);
    }

    private function decode(ResponseInterface $response, string $route): RestResponse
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
                ->withContext(['route' => $route, 'status' => $response->getStatusCode()]);
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values($values);
        }

        return new RestResponse($response->getStatusCode(), $decoded, $headers);
    }
}
