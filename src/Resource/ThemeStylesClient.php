<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ThemeStyleRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read stock block-theme global styles and bundled style variations. */
final readonly class ThemeStylesClient
{
    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query */
    public function get(string $stylesheet, array $query = []): ThemeStyleRecord
    {
        $data = $this->site->read($this->route($stylesheet), $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return ThemeStyleRecord::fromWordPress($data);
    }

    /** @param array<string, mixed> $query
     *  @return list<ThemeStyleRecord>
     */
    public function variations(string $stylesheet, array $query = []): array
    {
        $data = $this->site->read($this->route($stylesheet) . '/variations', $query)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw self::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item) || $item === [] || array_is_list($item)) {
                throw self::invalid();
            }
            $records[] = ThemeStyleRecord::fromWordPress($item);
        }
        return $records;
    }

    private function route(string $stylesheet): string
    {
        if (preg_match('~^[\pL\pN._-]+(?:/[\pL\pN._-]+)?$~uD', $stylesheet) !== 1) {
            throw new WordPressSdkException('Invalid theme stylesheet.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $parts = explode('/', $stylesheet);
        if (in_array('.', $parts, true) || in_array('..', $parts, true)) {
            throw new WordPressSdkException('Invalid theme stylesheet.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return 'wp/v2/global-styles/themes/' . implode('/', array_map(rawurlencode(...), $parts));
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid theme global styles response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
