<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\BlockTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read registered editor block types through WordPress Core REST. */
final readonly class BlockTypesClient
{
    private const ROUTE = 'wp/v2/block-types';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return list<BlockTypeRecord>
     */
    public function list(array $filters = []): array
    {
        return $this->collection(self::ROUTE, $filters);
    }

    /** @param array<string, mixed> $query
     *  @return list<BlockTypeRecord>
     */
    public function forNamespace(string $namespace, array $query = []): array
    {
        return $this->collection(self::ROUTE . '/' . self::segment($namespace), $query);
    }

    /** @param array<string, mixed> $query */
    public function get(string $namespace, string $name, array $query = []): BlockTypeRecord
    {
        $route = self::ROUTE . '/' . self::segment($namespace) . '/' . self::segment($name);
        $data = $this->site->read($route, $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $record = BlockTypeRecord::fromWordPress($data);
        if ($record->name !== $namespace . '/' . $name) {
            throw self::invalid();
        }
        return $record;
    }

    /** @param array<string, mixed> $query
     *  @return list<BlockTypeRecord>
     */
    private function collection(string $route, array $query): array
    {
        $data = $this->site->read($route, $query)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw self::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item)) {
                throw self::invalid();
            }
            $records[] = BlockTypeRecord::fromWordPress($item);
        }
        return $records;
    }

    private static function segment(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) {
            throw new WordPressSdkException('Invalid block type identifier.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $value;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid block type collection or item.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
