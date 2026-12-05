<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\WidgetEncodeResult;
use JOOservices\WordPressSdk\Dto\WidgetRenderResult;
use JOOservices\WordPressSdk\Dto\WidgetTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Discover widget types and ask WordPress to encode or render an instance. */
final readonly class WidgetTypesClient
{
    private const ROUTE = 'wp/v2/widget-types';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query
     *  @return list<WidgetTypeRecord>
     */
    public function list(array $query = []): array
    {
        $data = $this->site->read(self::ROUTE, $query)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw DefinitionFields::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item) || $item === [] || array_is_list($item)) {
                throw DefinitionFields::invalid();
            }
            $records[] = WidgetTypeRecord::fromWordPress($item);
        }
        return $records;
    }

    /** @param array<string, mixed> $query */
    public function get(string $id, array $query = []): WidgetTypeRecord
    {
        $data = DefinitionFields::record($this->site->read($this->route($id), $query));
        $record = WidgetTypeRecord::fromWordPress($data);
        if ($record->id !== $id) {
            throw DefinitionFields::invalid();
        }
        return $record;
    }

    /** @param array<array-key, mixed>|null $instance */
    public function encode(string $id, ?array $instance = null, ?string $formData = null): WidgetEncodeResult
    {
        $body = [];
        if ($instance !== null) {
            $body['instance'] = self::instance($instance);
        }
        if ($formData !== null) {
            $body['form_data'] = $formData;
        }
        return WidgetEncodeResult::fromWordPress($this->post($id, 'encode', $body));
    }

    /** @param array<array-key, mixed>|null $instance */
    public function render(string $id, ?array $instance = null): WidgetRenderResult
    {
        $body = $instance === null ? [] : ['instance' => self::instance($instance)];
        return WidgetRenderResult::fromWordPress($this->post($id, 'render', $body));
    }

    /** @param array<string, mixed> $body
     *  @return array<array-key, mixed>
     */
    private function post(string $id, string $action, array $body): array
    {
        return DefinitionFields::record(ApiResponse::fromHttpResult(
            $this->site->request('POST', $this->route($id) . '/' . $action, body: $body),
        ));
    }

    private function route(string $id): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $id) !== 1) {
            throw new WordPressSdkException('Invalid widget type ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $id;
    }

    /** @param array<array-key, mixed> $instance
     *  @return array<string, mixed>
     */
    private static function instance(array $instance): array
    {
        if ($instance !== [] && array_is_list($instance)) {
            throw self::invalidInstance();
        }
        foreach ($instance as $key => $value) {
            if (! is_string($key)) {
                throw self::invalidInstance();
            }
        }
        return $instance;
    }

    private static function invalidInstance(): WordPressSdkException
    {
        return new WordPressSdkException('Widget instance must be an object.', sdkCode: 'wordpresssdk.request.invalid');
    }
}
