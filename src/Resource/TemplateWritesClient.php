<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\TemplateDeletion;
use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Dto\TemplateWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Stock write operations for block-theme templates or template parts. */
final readonly class TemplateWritesClient
{
    private string $route;
    private string $type;

    public function __construct(private SiteClient $site, bool $parts = false)
    {
        $this->route = $parts ? 'wp/v2/template-parts' : 'wp/v2/templates';
        $this->type = $parts ? 'wp_template_part' : 'wp_template';
    }

    public function create(TemplateWrite $write): TemplateRecord
    {
        return $this->record(ApiResponse::fromHttpResult($this->site->request(
            'POST',
            $this->route,
            body: $this->body($write),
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
            $this->route . '/' . TemplatePath::id($id),
            ['force' => true],
        ))->data;
        if (! is_array($data) || array_is_list($data)) {
            throw self::invalid();
        }
        return TemplateDeletion::fromWordPress($data, $this->type);
    }

    private function write(string $method, string $id, TemplateWrite $write): TemplateRecord
    {
        $data = ApiResponse::fromHttpResult($this->site->request(
            $method,
            $this->route . '/' . TemplatePath::id($id),
            body: $this->body($write),
        ))->data;
        $record = $this->record($data);
        if ($record->id !== $id) {
            throw self::invalid();
        }
        return $record;
    }

    private function record(mixed $data): TemplateRecord
    {
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        return TemplateRecord::fromWordPress($data, $this->type);
    }

    /** @return array<string, mixed> */
    private function body(TemplateWrite $write): array
    {
        if (
            ($write->type !== null && $write->type !== $this->type)
            || ($this->type === 'wp_template' && $write->area !== null)
        ) {
            throw new WordPressSdkException(
                'Template type or area does not match the selected resource.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $write->toBody();
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid template response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
