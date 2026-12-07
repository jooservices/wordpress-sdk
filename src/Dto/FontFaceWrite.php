<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;

/** WordPress theme.json font-face settings for a URL or one uploaded file. */
final class FontFaceWrite extends Dto
{
    /** @param array<string, mixed> $settings */
    public function __construct(
        public readonly array $settings,
        public readonly int $themeJsonVersion = 3,
    ) {
        if ($themeJsonVersion < 2 || $themeJsonVersion > 3) {
            throw self::invalid();
        }
        if (! is_string($settings['fontFamily'] ?? null) || $settings['fontFamily'] === '') {
            throw self::invalid();
        }
        $src = $settings['src'] ?? null;
        if (is_string($src)) {
            if ($src === '') {
                throw self::invalid();
            }
        } elseif (is_array($src) && array_is_list($src) && $src !== []) {
            foreach ($src as $item) {
                if (! is_string($item) || $item === '') {
                    throw self::invalid();
                }
            }
        } else {
            throw self::invalid();
        }
    }

    /** @param array<string, mixed> $settings */
    public static function forUpload(array $settings, int $themeJsonVersion = 3): self
    {
        if (array_key_exists('src', $settings)) {
            throw self::invalid();
        }
        return new self([...$settings, 'src' => 'file-0'], $themeJsonVersion);
    }

    /** @return array{font_face_settings: string, theme_json_version: int} */
    public function toBody(): array
    {
        try {
            $encoded = json_encode($this->settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw self::invalid();
        }
        return ['font_face_settings' => $encoded, 'theme_json_version' => $this->themeJsonVersion];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-face settings.', sdkCode: 'wordpresssdk.request.invalid');
    }
}
