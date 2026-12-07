<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Font-family post and its theme.json typography data. */
final class FontFamilyRecord extends Dto
{
    /** @param array<string, mixed>|null $settings
     *  @param list<int>|null $fontFaces
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly int $id,
        public readonly ?array $settings,
        public readonly ?int $themeJsonVersion,
        public readonly ?array $fontFaces,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        $settings = $data['font_family_settings'] ?? null;
        $version = $data['theme_json_version'] ?? null;
        $faces = $data['font_faces'] ?? null;
        if (
            ! is_int($id) || $id < 1 || ($settings !== null && (! is_array($settings) || array_is_list($settings)))
            || ($version !== null && (! is_int($version) || $version < 2 || $version > 3))
            || ($faces !== null && (! is_array($faces) || ! array_is_list($faces)))
        ) {
            throw self::invalid();
        }
        $typedSettings = null;
        if ($settings !== null) {
            $typedSettings = [];
            foreach ($settings as $key => $value) {
                if (! is_string($key) || ! is_string($value)) {
                    throw self::invalid();
                }
                $typedSettings[$key] = $value;
            }
        }
        $typedFaces = null;
        if ($faces !== null) {
            $typedFaces = [];
            foreach ($faces as $face) {
                if (! is_int($face) || $face < 1) {
                    throw self::invalid();
                }
                $typedFaces[] = $face;
            }
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $record[$key] = $value;
        }
        return new self($id, $typedSettings, $version, $typedFaces, $record);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-family response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
