<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\TemplateDeletion;
use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Dto\TemplateWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Five stock write operations for block-theme templates. */
final readonly class TemplateWritesClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function create(TemplateWrite $write): TemplateRecord
    {
        return self::record(ApiResponse::fromHttpResult($this->site->request(
            'POST',
            'wp/v2/templates',
            body: $write->toBody(),
        ))->data);
    }

    public function update(string $id, TemplateWrite $write): TemplateRecord
    {
        return $this->write('POST', $id, $write);
    }

    public function replace(string $id, TemplateWrite $write): TemplateRecord
    {
        return $this->write('PUT', $id, $write);
    }

    public function patch(string $id, TemplateWrite $write): TemplateRecord
    {
        return $this->write('PATCH', $id, $write);
    }

    public function delete(string $id): TemplateDeletion
    {
        $data = ApiResponse::fromHttpResult($this->site->request(
            'DELETE',
            'wp/v2/templates/' . TemplatePath::id($id),
            ['force' => true],
        ))->data;
        if (! is_array($data) || array_is_list($data)) {
            throw self::invalid();
        }
        return TemplateDeletion::fromWordPress($data);
    }

    private function write(string $method, string $id, TemplateWrite $write): TemplateRecord
    {
        $data = ApiResponse::fromHttpResult($this->site->request(
            $method,
            'wp/v2/templates/' . TemplatePath::id($id),
            body: $write->toBody(),
        ))->data;
        $record = self::record($data);
        if ($record->id !== $id) {
            throw self::invalid();
        }
        return $record;
    }

    private static function record(mixed $data): TemplateRecord
    {
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return TemplateRecord::fromWordPress($data, 'wp_template');
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid template response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
