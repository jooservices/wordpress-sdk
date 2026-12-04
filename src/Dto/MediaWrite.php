<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Attachment fields accepted by the WordPress media REST endpoint. */
final class MediaWrite extends Dto
{
    /** @param array<string, mixed> $additional */
    public function __construct(
        public readonly ?string $altText = null,
        public readonly ?int $post = null,
        public readonly ?string $title = null,
        public readonly ?string $caption = null,
        public readonly ?string $description = null,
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
                $data[$name] = $value;
            }
        }
        if (array_intersect_key($this->additional, $data) !== []) {
            throw new WordPressSdkException('Duplicate media field.', sdkCode: 'wordpresssdk.request.invalid');
        }

        return array_replace($data, $this->additional);
    }
}
