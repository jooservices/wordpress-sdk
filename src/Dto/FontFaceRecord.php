<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A font face and its original WordPress response fields. */
final class FontFaceRecord extends Dto
{
    /** @param array<string, mixed>|null $settings
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly int $id,
        public readonly int $parent,
        public readonly ?array $settings,
        public readonly ?int $themeJsonVersion,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        $parent = $data['parent'] ?? null;
        $settings = $data['font_face_settings'] ?? null;
        $version = $data['theme_json_version'] ?? null;
        if (
            ! is_int($id) || $id < 1 || ! is_int($parent) || $parent < 1
            || ($settings !== null && (! is_array($settings) || array_is_list($settings)))
            || ($version !== null && (! is_int($version) || $version < 2 || $version > 3))
        ) {
            throw self::invalid();
        }
        $typedSettings = null;
        if ($settings !== null) {
            $typedSettings = [];
            foreach ($settings as $key => $value) {
                if (! is_string($key)) {
                    throw self::invalid();
                }
                $typedSettings[$key] = $value;
            }
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $record[$key] = $value;
        }
        return new self($id, $parent, $typedSettings, $version, $record);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-face response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
