<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A registered classic-menu location and its assigned menu term ID. */
final class MenuLocationRecord extends Dto
{
    /** @param array<array-key, mixed> $additional */
    private function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?int $menu,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $location): self
    {
        if (
            $location === '' || ! array_key_exists('name', $data)
            || ! (is_string($data['name']) || is_int($data['name']))
            || (string) $data['name'] !== $location
        ) {
            throw self::invalid();
        }
        $description = $data['description'] ?? null;
        $menu = $data['menu'] ?? null;
        if (($description !== null && ! is_string($description)) || ($menu !== null && ! is_int($menu))) {
            throw self::invalid();
        }
        return new self(
            $location,
            $description,
            $menu,
            array_diff_key($data, array_flip(['name', 'description', 'menu'])),
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid menu location data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
