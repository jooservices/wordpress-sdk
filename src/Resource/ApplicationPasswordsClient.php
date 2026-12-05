<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordBulkDeletion;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordCollection;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordCreated;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordDeletion;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Application Password API for one WordPress user. */
final readonly class ApplicationPasswordsClient
{
    private string $route;

    public function __construct(private SiteClient $site, int|string $user = 'me')
    {
        if ($user !== 'me' && (! is_int($user) || $user < 1)) {
            throw new WordPressSdkException(
                'Application Password user must be me or a positive ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $this->route = 'wp/v2/users/' . $user . '/application-passwords';
    }

    public function list(string $context = 'view'): ApplicationPasswordCollection
    {
        $data = $this->site->read($this->route, ['context' => $context])->data;
        if (! is_array($data)) {
            throw self::invalid();
        }
        return ApplicationPasswordCollection::fromWordPress($data);
    }

    public function create(string $name, ?string $appId = null): ApplicationPasswordCreated
    {
        return ApplicationPasswordCreated::fromHttpResult(
            $this->site->request('POST', $this->route, body: self::fields($name, $appId))
        );
    }

    public function update(string $uuid, string $name): ApplicationPasswordRecord
    {
        return $this->write('POST', $uuid, $name);
    }

    public function replace(string $uuid, string $name): ApplicationPasswordRecord
    {
        return $this->write('PUT', $uuid, $name);
    }

    public function patch(string $uuid, string $name): ApplicationPasswordRecord
    {
        return $this->write('PATCH', $uuid, $name);
    }

    public function delete(string $uuid): ApplicationPasswordDeletion
    {
        $data = ApiResponse::fromHttpResult(
            $this->site->request('DELETE', $this->route . '/' . self::uuid($uuid))
        )->data;
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw self::invalid();
        }
        return ApplicationPasswordDeletion::fromWordPress($data);
    }

    public function deleteAll(): ApplicationPasswordBulkDeletion
    {
        $data = ApiResponse::fromHttpResult($this->site->request('DELETE', $this->route))->data;
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw self::invalid();
        }
        return ApplicationPasswordBulkDeletion::fromWordPress($data);
    }

    public function get(string $uuid, string $context = 'view'): ApplicationPasswordRecord
    {
        return self::record($this->site->read($this->route . '/' . self::uuid($uuid), ['context' => $context]));
    }

    public function introspect(string $context = 'view'): ApplicationPasswordRecord
    {
        return self::record($this->site->read($this->route . '/introspect', ['context' => $context]));
    }

    private function write(string $method, string $uuid, string $name): ApplicationPasswordRecord
    {
        $route = $this->route . '/' . self::uuid($uuid);
        return self::record(ApiResponse::fromHttpResult(
            $this->site->request($method, $route, body: self::fields($name, null))
        ));
    }

    /** @return array<string, string> */
    private static function fields(?string $name, ?string $appId): array
    {
        if ($name !== null && trim($name) === '') {
            throw new WordPressSdkException(
                'Application Password name must contain non-whitespace text.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        if (
            $appId !== null && $appId !== ''
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $appId) !== 1
        ) {
            throw new WordPressSdkException(
                'Application Password app_id must be a UUID or empty string.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $body = [];
        if ($name !== null) {
            $body['name'] = $name;
        }
        if ($appId !== null) {
            $body['app_id'] = $appId;
        }
        return $body;
    }

    private static function uuid(string $uuid): string
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid) !== 1) {
            throw new WordPressSdkException(
                'Application Password UUID is invalid.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $uuid;
    }

    private static function record(#[\SensitiveParameter] ApiResponse $response): ApplicationPasswordRecord
    {
        if (! is_array($response->data) || ($response->data !== [] && array_is_list($response->data))) {
            throw self::invalid();
        }
        return ApplicationPasswordRecord::fromWordPress($response->data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid Application Password metadata.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
