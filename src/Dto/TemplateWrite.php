<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Stock block-theme template and template-part fields; content remains serialized block markup. */
final class TemplateWrite extends Dto
{
    /** @param array<array-key, mixed> $additional */
    public function __construct(
        public readonly ?string $content = null,
        public readonly ?string $title = null,
        public readonly ?string $slug = null,
        public readonly ?string $theme = null,
        public readonly ?string $status = null,
        public readonly ?string $description = null,
        public readonly ?int $author = null,
        public readonly ?string $type = null,
        public readonly array $additional = [],
        public readonly ?string $area = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        foreach (['content', 'title', 'slug', 'theme', 'status', 'description', 'author', 'type', 'area'] as $field) {
            if ($this->{$field} !== null) {
                $body[$field] = $this->{$field};
            }
        }
        foreach ($this->additional as $field => $value) {
            if (
                ! is_string($field)
                || array_key_exists($field, $body)
                || in_array(
                    $field,
                    ['content', 'title', 'slug', 'theme', 'status', 'description', 'author', 'type', 'area', 'id'],
                    true,
                )
            ) {
                throw new WordPressSdkException(
                    'Invalid or duplicate template field.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            $body[$field] = $value;
        }
        return $body;
    }
}
