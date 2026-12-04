<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A WordPress REST user record; fields omitted by context or projection remain null. */
final class UserRecord extends Dto
{
    /** @param list<string>|null $roles
     *  @param array<array-key, mixed>|null $avatarUrls
     *  @param array<array-key, mixed>|null $capabilities
     *  @param array<array-key, mixed>|null $extraCapabilities
     *  @param array<array-key, mixed>|null $meta
     *  @param array<array-key, mixed> $additional
     */
    private function __construct(
        public readonly int $id,
        public readonly ?string $name,
        public readonly ?string $slug,
        public readonly ?string $link,
        public readonly ?string $description,
        public readonly ?string $url,
        public readonly ?string $email,
        public readonly ?string $username,
        public readonly ?string $firstName,
        public readonly ?string $lastName,
        public readonly ?string $nickname,
        public readonly ?string $locale,
        public readonly ?string $registeredDate,
        public readonly ?array $roles,
        public readonly ?array $avatarUrls,
        public readonly ?array $capabilities,
        public readonly ?array $extraCapabilities,
        public readonly ?array $meta,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_int($id) || $id < 1) {
            throw self::invalid();
        }
        foreach (['password', 'user_pass', 'application_password', 'application_passwords'] as $secret) {
            if (array_key_exists($secret, $data)) {
                throw self::invalid();
            }
        }
        return new self(
            $id,
            self::text($data, 'name'),
            self::text($data, 'slug'),
            self::text($data, 'link'),
            self::text($data, 'description'),
            self::text($data, 'url'),
            self::text($data, 'email'),
            self::text($data, 'username'),
            self::text($data, 'first_name'),
            self::text($data, 'last_name'),
            self::text($data, 'nickname'),
            self::text($data, 'locale'),
            self::text($data, 'registered_date'),
            self::strings($data, 'roles'),
            self::map($data, 'avatar_urls'),
            self::map($data, 'capabilities'),
            self::map($data, 'extra_capabilities'),
            self::map($data, 'meta'),
            array_diff_key($data, array_flip([
                'id', 'name', 'slug', 'link', 'description', 'url', 'email', 'username',
                'first_name', 'last_name', 'nickname', 'locale', 'registered_date',
                'roles', 'avatar_urls', 'capabilities', 'extra_capabilities', 'meta',
            ])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        if (! is_string($data[$key])) {
            throw self::invalid();
        }
        return $data[$key];
    }

    /** @param array<array-key, mixed> $data
     *  @return list<string>|null
     */
    private static function strings(array $data, string $key): ?array
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalid();
        }
        foreach ($value as $item) {
            if (! is_string($item)) {
                throw self::invalid();
            }
        }
        return $value;
    }

    /** @param array<array-key, mixed> $data
     *  @return array<array-key, mixed>|null
     */
    private static function map(array $data, string $key): ?array
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid();
        }
        return $value;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid user data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
