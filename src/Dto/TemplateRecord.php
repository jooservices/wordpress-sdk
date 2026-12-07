<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A block-theme template or template part, preserving complete REST data. */
final class TemplateRecord extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $theme,
        public readonly ?string $slug,
        public readonly ?RawRenderedField $title,
        public readonly ?RawRenderedField $content,
        public readonly ?string $status,
        public readonly ?string $source,
        public readonly ?string $origin,
        public readonly ?string $area,
        public readonly ?int $wpId,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, ?string $expectedType = null): self
    {
        $id = $data['id'] ?? null;
        $type = $data['type'] ?? null;
        if (
            ! is_string($id) || $id === '' || ! is_string($type)
            || ! in_array($type, ['wp_template', 'wp_template_part'], true)
            || ($expectedType !== null && $type !== $expectedType)
        ) {
            throw self::invalid();
        }
        $wpId = $data['wp_id'] ?? null;
        if ($wpId !== null && (! is_int($wpId) || $wpId < 0)) {
            throw self::invalid();
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $record[$key] = $value;
        }
        return new self(
            $id,
            $type,
            self::text($data, 'theme'),
            self::text($data, 'slug'),
            self::field($data, 'title'),
            self::field($data, 'content'),
            self::text($data, 'status'),
            self::text($data, 'source'),
            self::text($data, 'origin'),
            self::text($data, 'area'),
            $wpId,
            $record,
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw self::invalid();
        }
        return $value;
    }

    /** @param array<array-key, mixed> $data */
    private static function field(array $data, string $key): ?RawRenderedField
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid();
        }
        return RawRenderedField::fromWordPress($value);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid template response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
