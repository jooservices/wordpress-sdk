<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Metadata returned by Application Password read routes; never contains the generated secret. */
final class ApplicationPasswordRecord extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $uuid,
        public readonly string $name,
        public readonly ?string $appId,
        public readonly ?string $created,
        public readonly ?string $lastUsed,
        public readonly ?string $lastIp,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(#[\SensitiveParameter] array $data): self
    {
        foreach (['password', 'user_pass', 'application_password'] as $secret) {
            if (array_key_exists($secret, $data)) {
                throw self::invalid();
            }
        }
        $uuid = $data['uuid'] ?? null;
        $name = $data['name'] ?? null;
        if (
            ! is_string($uuid)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid) !== 1
            || ! is_string($name) || $name === ''
        ) {
            throw self::invalid();
        }
        $additional = [];
        foreach ($data as $field => $value) {
            if (! is_string($field)) {
                throw self::invalid();
            }
            if (! in_array($field, ['uuid', 'name', 'app_id', 'created', 'last_used', 'last_ip'], true)) {
                $additional[$field] = $value;
            }
        }
        return new self(
            $uuid,
            $name,
            self::optionalText($data, 'app_id'),
            self::optionalText($data, 'created'),
            self::optionalText($data, 'last_used'),
            self::optionalText($data, 'last_ip'),
            $additional,
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function optionalText(array $data, string $field): ?string
    {
        if (! array_key_exists($field, $data) || $data[$field] === null) {
            return null;
        }
        if (! is_string($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid Application Password metadata.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
