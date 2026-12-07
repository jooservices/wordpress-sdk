<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Theme JSON settings and styles, preserving the complete WordPress response. */
final class ThemeStyleRecord extends Dto
{
    /** @param array<string, mixed> $settings
     *  @param array<string, mixed> $styles
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly array $settings,
        public readonly array $styles,
        public readonly ?string $title,
        public readonly ?int $version,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $record = self::object($data);
        $settings = self::object($record['settings'] ?? null);
        $styles = self::object($record['styles'] ?? null);
        $title = $data['title'] ?? null;
        $version = $data['version'] ?? null;
        if (
            ($title !== null && ! is_string($title))
            || ($version !== null && (! is_int($version) || $version < 1))
        ) {
            throw self::invalid();
        }
        return new self($settings, $styles, $title, $version, $record);
    }

    /** @return array<string, mixed> */
    private static function object(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid();
        }
        $record = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $record[$key] = $item;
        }
        return $record;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid theme global styles response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
