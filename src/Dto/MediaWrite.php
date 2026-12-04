<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Attachment fields accepted by the WordPress media REST endpoint. */
final class MediaWrite extends Dto
{
    /**
     * @param array<array-key, mixed>|string|null $title
     * @param array<array-key, mixed>|string|null $caption
     * @param array<array-key, mixed>|string|null $description
     * @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?string $altText = null,
        public readonly ?int $post = null,
        public readonly string | array | null $title = null,
        public readonly string | array | null $caption = null,
        public readonly string | array | null $description = null,
        public readonly array $additional = [],
    ) {
        if ($post !== null && $post < 0) {
            throw new WordPressSdkException(
                'Media parent ID must be nonnegative.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $data = [];
        $known = [
            'alt_text' => $this->altText,
            'post' => $this->post,
            'title' => $this->title,
            'caption' => $this->caption,
            'description' => $this->description,
        ];
        foreach ($known as $name => $value) {
            if ($value !== null) {
                if (is_array($value)) {
                    self::assertRawField($value);
                    if ($name === 'title') {
                        $value = $value['raw'];
                    }
                }
                $data[$name] = $value;
            }
        }
        if (array_intersect_key($this->additional, $data) !== []) {
            throw new WordPressSdkException('Duplicate media field.', sdkCode: 'wordpresssdk.request.invalid');
        }

        return array_replace($data, $this->additional);
    }

    /** @param array<array-key, mixed> $value */
    private static function assertRawField(array $value): void
    {
        if (array_keys($value) !== ['raw'] || ! is_string($value['raw'])) {
            throw new WordPressSdkException(
                'A media text object must contain one raw string.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }
}
