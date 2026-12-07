<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;

/** The stock font-family write contract; WordPress expects JSON text for settings. */
final class FontFamilyWrite extends Dto
{
    /** @param array<string, mixed> $settings */
    public function __construct(
        public readonly array $settings,
        public readonly int $themeJsonVersion = 3,
    ) {
        if ($themeJsonVersion < 2 || $themeJsonVersion > 3) {
            throw self::invalid();
        }
        foreach (['name', 'slug', 'fontFamily'] as $required) {
            if (! is_string($settings[$required] ?? null) || $settings[$required] === '') {
                throw self::invalid();
            }
        }
        foreach ($settings as $key => $value) {
            if (
                ! in_array($key, ['name', 'slug', 'fontFamily', 'preview'], true)
                || ! is_string($value)
            ) {
                throw self::invalid();
            }
        }
    }

    /** @return array{font_family_settings: string, theme_json_version: int} */
    public function toBody(): array
    {
        try {
            $encoded = json_encode($this->settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw self::invalid();
        }
        return [
            'font_family_settings' => $encoded,
            'theme_json_version' => $this->themeJsonVersion,
        ];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-family settings.', sdkCode: 'wordpresssdk.request.invalid');
    }
}
