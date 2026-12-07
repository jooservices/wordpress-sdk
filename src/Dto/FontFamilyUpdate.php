<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;

/** A partial POST update; the family slug is immutable in WordPress. */
final class FontFamilyUpdate extends Dto
{
    /** @param array<string, mixed> $settings */
    public function __construct(
        public readonly array $settings,
        public readonly ?int $themeJsonVersion = null,
    ) {
        if ($settings === [] || ($themeJsonVersion !== null && ($themeJsonVersion < 2 || $themeJsonVersion > 3))) {
            throw self::invalid();
        }
        foreach ($settings as $key => $value) {
            if (
                ! in_array($key, ['name', 'fontFamily', 'preview'], true)
                || ! is_string($value)
                || ($key !== 'preview' && $value === '')
            ) {
                throw self::invalid();
            }
        }
    }

    /** @return array<string, string|int> */
    public function toBody(): array
    {
        try {
            $encoded = json_encode($this->settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw self::invalid();
        }
        $body = ['font_family_settings' => $encoded];
        if ($this->themeJsonVersion !== null) {
            $body['theme_json_version'] = $this->themeJsonVersion;
        }
        return $body;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-family update.', sdkCode: 'wordpresssdk.request.invalid');
    }
}
