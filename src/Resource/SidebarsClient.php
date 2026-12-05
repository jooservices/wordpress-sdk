<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\DefinitionFields;
use JOOservices\WordPressSdk\Dto\SidebarRecord;
use JOOservices\WordPressSdk\Dto\SidebarWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Typed reads and widget-order updates for registered WordPress sidebars. */
final readonly class SidebarsClient
{
    private const ROUTE = 'wp/v2/sidebars';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query
     *  @return list<SidebarRecord>
     */
    public function list(array $query = []): array
    {
        $data = $this->site->read(self::ROUTE, $query)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw DefinitionFields::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                throw DefinitionFields::invalid();
            }
            $records[] = SidebarRecord::fromWordPress($item);
        }
        return $records;
    }

    /** @param array<string, mixed> $query */
    public function get(string $id, array $query = []): SidebarRecord
    {
        return SidebarRecord::fromWordPress(DefinitionFields::record($this->site->read(self::route($id), $query)), $id);
    }

    public function update(string $id, SidebarWrite $write): SidebarRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(string $id, SidebarWrite $write): SidebarRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(string $id, SidebarWrite $write): SidebarRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    private function write(string $method, string $id, SidebarWrite $write): SidebarRecord
    {
        $route = self::route($id);
        return SidebarRecord::fromWordPress(DefinitionFields::record(ApiResponse::fromHttpResult(
            $this->site->request($method, $route, body: $write->toBody()),
        )), $id);
    }

    private static function route(string $id): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $id) !== 1) {
            throw new WordPressSdkException('Invalid sidebar ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $id;
    }
}
