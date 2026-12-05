<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** WordPress directory/database sizes with every registered component retained. */
final class SiteHealthDirectorySizes extends Dto
{
    /** @param array<string, array<string, mixed>> $components
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly int $raw,
        public readonly array $components,
        public readonly array $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $raw = $data['raw'] ?? null;
        $total = $data['total_size'] ?? null;
        if (! is_int($raw) || $raw < 0 || ! is_array($total) || array_is_list($total)) {
            throw self::invalid();
        }
        $components = [];
        foreach ($data as $name => $value) {
            if ($name === 'raw') {
                continue;
            }
            if (! is_array($value) || array_is_list($value)) {
                throw self::invalid();
            }
            $component = [];
            foreach ($value as $key => $entry) {
                if (! is_string($key)) {
                    throw self::invalid();
                }
                $component[$key] = $entry;
            }
            $components[$name] = $component;
        }
        return new self($raw, $components, $data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid Site Health directory sizes.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
