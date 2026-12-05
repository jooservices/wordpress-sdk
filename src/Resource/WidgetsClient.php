<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\WidgetDeletion;
use JOOservices\WordPressSdk\Dto\WidgetRecord;
use JOOservices\WordPressSdk\Dto\WidgetWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed CRUD for the stock wp/v2/widgets REST collection. */
final readonly class WidgetsClient
{
    private const ROUTE = 'wp/v2/widgets';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query
     *  @return list<WidgetRecord>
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
            $records[] = WidgetRecord::fromWordPress($item);
        }
        return $records;
    }

    /** @param array<string, mixed> $query */
    public function get(string $id, array $query = []): WidgetRecord
    {
        return WidgetRecord::fromWordPress(
            DefinitionFields::record($this->site->read(self::route($id), $query)),
            $id,
        );
    }

    public function create(WidgetWrite $write): WidgetRecord
    {
        $record = WidgetRecord::fromWordPress($this->post(self::ROUTE, $write->toBody()));
        if ($record->id === null) {
            throw DefinitionFields::invalid();
        }
        return $record;
    }

    public function update(string $id, WidgetWrite $write): WidgetRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(string $id, WidgetWrite $write): WidgetRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(string $id, WidgetWrite $write): WidgetRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(string $id, bool $force = true): WidgetDeletion
    {
        $data = DefinitionFields::record(ApiResponse::fromHttpResult(
            $this->site->request('DELETE', self::route($id), ['force' => $force]),
        ));
        return WidgetDeletion::fromWordPress($data, $id);
    }

    private function write(string $method, string $id, WidgetWrite $write): WidgetRecord
    {
        $route = self::route($id);
        $body = $write->toBody();
        if (array_key_exists('id', $body) && $body['id'] !== $id) {
            throw new WordPressSdkException(
                'Widget body ID conflicts with route ID.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return WidgetRecord::fromWordPress(DefinitionFields::record(ApiResponse::fromHttpResult(
            $this->site->request($method, $route, body: $body),
        )), $id);
    }

    /** @param array<string, mixed> $body
     *  @return array<array-key, mixed>
     */
    private function post(string $route, array $body): array
    {
        return DefinitionFields::record(ApiResponse::fromHttpResult($this->site->request('POST', $route, body: $body)));
    }

    private static function route(string $id): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $id) !== 1) {
            throw new WordPressSdkException('Invalid widget ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $id;
    }
}
