<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\MenuLocationRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read-only classic-menu locations; menu assignment writes use MenusClient. */
final readonly class MenuLocationsClient
{
    private const ROUTE = 'wp/v2/menu-locations';

    public function __construct(private SiteClient $site)
    {
    }

    /** @return array<array-key, MenuLocationRecord> Indexed by WordPress location slug. */
    public function list(string $context = 'view'): array
    {
        $response = $this->site->read(self::ROUTE, ['context' => $context]);
        $data = $response->data;
        if (! is_array($data)) {
            throw self::invalid();
        }
        if ($data === []) {
            return [];
        }
        $locations = [];
        foreach ($data as $name => $record) {
            $location = (string) $name;
            if (! self::validLocation($location) || ! is_array($record)) {
                throw self::invalid();
            }
            $locations[$location] = MenuLocationRecord::fromWordPress($record, $location);
        }
        return $locations;
    }

    /** @param string|list<string>|null $fields */
    public function get(
        string $location,
        string $context = 'view',
        string | array | null $fields = null,
    ): MenuLocationRecord {
        if (! self::validLocation($location)) {
            throw new WordPressSdkException(
                'Menu location must be an alphanumeric, underscore or hyphen slug.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $response = $this->site->read(self::ROUTE . '/' . rawurlencode($location), self::query($context, $fields));
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        return MenuLocationRecord::fromWordPress($response->data, $location);
    }

    private static function validLocation(string $location): bool
    {
        return $location !== '' && preg_match('/^[A-Za-z0-9_-]+$/D', $location) === 1;
    }

    /** @param string|list<string>|null $fields
     *  @return array<string, mixed>
     */
    private static function query(string $context, string | array | null $fields): array
    {
        $query = ['context' => $context];
        if (is_string($fields) && $fields !== '') {
            $names = array_map('trim', explode(',', $fields));
            $query['_fields'] = in_array('name', $names, true) ? $fields : $fields . ',name';
        } elseif (is_array($fields) && $fields !== []) {
            if (! in_array('name', $fields, true)) {
                $fields[] = 'name';
            }
            $query['_fields'] = $fields;
        }
        return $query;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid menu locations.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
