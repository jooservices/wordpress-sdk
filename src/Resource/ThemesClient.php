<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ThemeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read installed themes through the stock WordPress REST API. */
final readonly class ThemesClient
{
    private const ROUTE = 'wp/v2/themes';

    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $filters
     *  @return list<ThemeRecord>
     */
    public function list(array $filters = []): array
    {
        $data = $this->site->read(self::ROUTE, $filters)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw self::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item)) {
                throw self::invalid();
            }
            $records[] = ThemeRecord::fromWordPress($item);
        }
        return $records;
    }

    /** @param array<string, mixed> $query */
    public function get(string $stylesheet, array $query = []): ThemeRecord
    {
        if (preg_match('~^[\pL\pN._-]+(?:/[\pL\pN._-]+)?$~uD', $stylesheet) !== 1) {
            throw new WordPressSdkException('Invalid theme stylesheet.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $segments = explode('/', $stylesheet);
        if (in_array('.', $segments, true) || in_array('..', $segments, true)) {
            throw new WordPressSdkException('Invalid theme stylesheet.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $route = self::ROUTE . '/' . implode('/', array_map(rawurlencode(...), $segments));
        $data = $this->site->read($route, $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return ThemeRecord::fromWordPress($data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid theme collection or item.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
