<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read block-theme templates or template parts through stock REST routes. */
final readonly class TemplatesClient
{
    private string $route;
    private string $type;

    public function __construct(private SiteClient $site, bool $parts = false)
    {
        $this->route = $parts ? 'wp/v2/template-parts' : 'wp/v2/templates';
        $this->type = $parts ? 'wp_template_part' : 'wp_template';
    }

    /** @param array<string, mixed> $filters
     *  @return list<TemplateRecord>
     */
    public function list(array $filters = []): array
    {
        $data = $this->site->read($this->route, $filters)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw self::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item) || $item === [] || array_is_list($item)) {
                throw self::invalid();
            }
            $records[] = TemplateRecord::fromWordPress($item, $this->type);
        }
        return $records;
    }

    /** @param array<string, mixed> $query */
    public function get(string $id, array $query = []): TemplateRecord
    {
        $route = $this->route . '/' . self::pathId($id);
        $data = $this->site->read($route, $query)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $record = TemplateRecord::fromWordPress($data, $this->type);
        if ($record->id !== $id) {
            throw self::invalid();
        }
        return $record;
    }

    /** Resolve a WordPress template fallback. A 200 empty object means none.
     *  @param array<string, mixed> $options
     */
    public function lookup(string $slug, array $options = []): ?TemplateRecord
    {
        if (
            array_key_exists('slug', $options)
            || (array_key_exists('is_custom', $options) && ! is_bool($options['is_custom']))
            || (array_key_exists('template_prefix', $options) && ! is_string($options['template_prefix']))
            || preg_match('/[\x00-\x1F\x7F]/', $slug) === 1
        ) {
            throw new WordPressSdkException(
                'Invalid template lookup arguments.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $result = $this->site->request('GET', $this->route . '/lookup', [...$options, 'slug' => $slug]);
        $data = ApiResponse::fromHttpResult($result)->data;
        if ($data === [] && json_decode($result->body) instanceof \stdClass) {
            return null;
        }
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        // WordPress can return a wp_template from the template-parts lookup route.
        return TemplateRecord::fromWordPress($data);
    }

    private static function pathId(string $id): string
    {
        if (preg_match('~^[\pL\pN._-]+(?:/[\pL\pN._-]+)?//[\pL\pN._-]+$~uD', $id) !== 1) {
            throw new WordPressSdkException('Invalid template ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $parts = explode('/', $id);
        if (in_array('.', $parts, true) || in_array('..', $parts, true)) {
            throw new WordPressSdkException('Invalid template ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return implode('/', array_map(rawurlencode(...), $parts));
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid template response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
