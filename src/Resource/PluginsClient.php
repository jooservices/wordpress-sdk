<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\PluginRecord;
use JOOservices\WordPressSdk\Dto\PluginDeletion;
use JOOservices\WordPressSdk\Dto\PluginInstall;
use JOOservices\WordPressSdk\Dto\PluginStatusWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read the WordPress plugin collection and individual plugin metadata. */
final readonly class PluginsClient
{
    private const ROUTE = 'wp/v2/plugins';

    public function __construct(private SiteClient $site)
    {
    }

    public function install(PluginInstall $request): PluginRecord
    {
        $result = ApiResponse::fromHttpResult($this->site->request('POST', self::ROUTE, body: $request->toBody()));
        $data = $result->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return PluginRecord::fromWordPress($data);
    }

    /** @param array<string, mixed> $filters
     *  @return list<PluginRecord>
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
            $records[] = PluginRecord::fromWordPress($item);
        }
        return $records;
    }

    public function get(string $plugin, string $context = 'view'): PluginRecord
    {
        $data = $this->site->read(self::item($plugin), ['context' => $context])->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return PluginRecord::fromWordPress($data);
    }

    public function delete(string $plugin, string $context = 'view'): PluginDeletion
    {
        $response = ApiResponse::fromHttpResult($this->site->request(
            'DELETE',
            self::item($plugin),
            ['context' => $context],
        ));
        $data = $response->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        $deletion = PluginDeletion::fromWordPress($data);
        if ($deletion->previous->plugin !== $plugin) {
            throw self::invalid();
        }
        return $deletion;
    }

    public function update(string $plugin, PluginStatusWrite $write, string $context = 'view'): PluginRecord
    {
        return $this->write('POST', $plugin, $write, $context);
    }

    public function replace(string $plugin, PluginStatusWrite $write, string $context = 'view'): PluginRecord
    {
        return $this->write('PUT', $plugin, $write, $context);
    }

    public function patch(string $plugin, PluginStatusWrite $write, string $context = 'view'): PluginRecord
    {
        return $this->write('PATCH', $plugin, $write, $context);
    }

    private function write(string $method, string $plugin, PluginStatusWrite $write, string $context): PluginRecord
    {
        $response = ApiResponse::fromHttpResult($this->site->request(
            $method,
            self::item($plugin),
            ['context' => $context],
            $write->toBody(),
        ));
        $data = $response->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return PluginRecord::fromWordPress($data);
    }

    private static function item(string $plugin): string
    {
        if (preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)?$~D', $plugin) !== 1) {
            throw new WordPressSdkException('Invalid plugin identifier.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return self::ROUTE . '/' . $plugin;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid plugin collection or item.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
