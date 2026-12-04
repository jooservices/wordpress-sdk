<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Typed attachment metadata with unknown WordPress extension fields preserved. */
final class MediaRecord extends Dto
{
    public readonly ?RawRenderedField $title;

    public readonly ?RawRenderedField $caption;

    public readonly ?RawRenderedField $description;

    /** @param array<array-key, mixed> $mediaDetails
     *  @param array<array-key, mixed> $additional
     *  @param array{title: ?RawRenderedField, caption: ?RawRenderedField, description: ?RawRenderedField} $rendered
     */
    private function __construct(
        public readonly int $id,
        public readonly ?string $status,
        public readonly ?string $sourceUrl,
        public readonly ?string $mimeType,
        public readonly ?string $mediaType,
        public readonly ?string $altText,
        public readonly ?int $post,
        array $rendered,
        public readonly array $mediaDetails,
        public readonly array $additional,
    ) {
        $this->title = $rendered['title'];
        $this->caption = $rendered['caption'];
        $this->description = $rendered['description'];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_int($id) || $id < 1 || ($data['type'] ?? 'attachment') !== 'attachment') {
            throw self::invalid();
        }
        $post = $data['post'] ?? null;
        if ($post !== null && (! is_int($post) || $post < 0)) {
            throw self::invalid();
        }
        $details = $data['media_details'] ?? [];
        if (! is_array($details)) {
            throw self::invalid();
        }

        return new self(
            $id,
            self::string($data, 'status'),
            self::string($data, 'source_url'),
            self::string($data, 'mime_type'),
            self::string($data, 'media_type'),
            self::string($data, 'alt_text'),
            $post,
            [
                'title' => self::rendered($data, 'title'),
                'caption' => self::rendered($data, 'caption'),
                'description' => self::rendered($data, 'description'),
            ],
            $details,
            array_diff_key($data, array_flip([
                'id', 'type', 'status', 'source_url', 'mime_type', 'media_type', 'alt_text', 'post',
                'title', 'caption', 'description', 'media_details',
            ])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function string(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_string($data[$key])) {
            throw self::invalid();
        }

        return $data[$key];
    }

    /** @param array<array-key, mixed> $data */
    private static function rendered(array $data, string $key): ?RawRenderedField
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_array($data[$key]) || ($data[$key] !== [] && array_is_list($data[$key]))) {
            throw self::invalid();
        }

        return RawRenderedField::fromWordPress($data[$key]);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid media metadata.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
