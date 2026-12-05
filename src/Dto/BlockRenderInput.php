<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Request for either block-renderer GET or POST; attributes remain a nested map. */
final class BlockRenderInput extends Dto
{
    /** @param array<array-key, mixed> $attributes
     *  @param array<array-key, mixed> $additional
     */
    public function __construct(
        public readonly string $name,
        public readonly array $attributes = [],
        public readonly string $context = 'edit',
        public readonly ?int $postId = null,
        public readonly array $additional = [],
    ) {
        if (preg_match('~^[a-z0-9-]+/[a-z0-9-]+$~D', $name) !== 1) {
            throw self::invalid();
        }
        if ($context !== 'edit') {
            throw self::invalid();
        }
        if ($attributes !== [] && array_is_list($attributes)) {
            throw self::invalid();
        }
        foreach ($attributes as $key => $value) {
            if (! is_string($key) || $key === '') {
                throw self::invalid();
            }
        }
    }

    public function route(): string
    {
        return 'wp/v2/block-renderer/' . $this->name;
    }

    /** @return array<string, mixed> */
    public function toParams(): array
    {
        $params = ['context' => $this->context];
        if ($this->attributes !== []) {
            $params['attributes'] = $this->attributes;
        }
        if ($this->postId !== null) {
            $params['post_id'] = $this->postId;
        }
        foreach ($this->additional as $key => $value) {
            if (
                ! is_string($key) || $key === ''
                || in_array($key, ['name', 'context', 'attributes', 'post_id'], true)
            ) {
                throw self::invalid();
            }
            $params[$key] = $value;
        }
        return $params;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid block renderer request.',
            sdkCode: 'wordpresssdk.request.invalid',
        );
    }
}
