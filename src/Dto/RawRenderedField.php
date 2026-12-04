<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress title, content and excerpt fields vary with the requested context. */
final class RawRenderedField extends Dto
{
    /** @param array<array-key, mixed> $additional */
    public function __construct(
        public readonly ?string $raw,
        public readonly ?string $rendered,
        public readonly ?bool $protected,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        foreach (['raw', 'rendered'] as $key) {
            if (array_key_exists($key, $data) && ! is_string($data[$key])) {
                throw self::invalid();
            }
        }
        if (array_key_exists('protected', $data) && ! is_bool($data['protected'])) {
            throw self::invalid();
        }

        $raw = $data['raw'] ?? null;
        $rendered = $data['rendered'] ?? null;
        $protected = $data['protected'] ?? null;

        return new self(
            is_string($raw) ? $raw : null,
            is_string($rendered) ? $rendered : null,
            is_bool($protected) ? $protected : null,
            array_diff_key($data, array_flip(['raw', 'rendered', 'protected'])),
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid text field.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
