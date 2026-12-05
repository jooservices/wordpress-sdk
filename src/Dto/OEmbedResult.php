<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Typed JSON oEmbed document; HTML is retained exactly as WordPress supplied it. */
final class OEmbedResult extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $type,
        public readonly string $version,
        public readonly string $title,
        public readonly string $html,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ?string $providerName,
        public readonly ?string $providerUrl,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if ($data === [] || array_is_list($data)) {
            throw self::invalid();
        }
        foreach (['type', 'version', 'title', 'html'] as $name) {
            if (! is_string($data[$name] ?? null)) {
                throw self::invalid();
            }
        }
        $width = $data['width'] ?? null;
        $height = $data['height'] ?? null;
        $providerName = $data['provider_name'] ?? null;
        $providerUrl = $data['provider_url'] ?? null;
        if (
            ($width !== null && (! is_int($width) || $width < 0))
            || ($height !== null && (! is_int($height) || $height < 0))
            || ($providerName !== null && ! is_string($providerName))
            || ($providerUrl !== null && ! is_string($providerUrl))
        ) {
            throw self::invalid();
        }

        return new self(
            $data['type'],
            $data['version'],
            $data['title'],
            $data['html'],
            $width,
            $height,
            $providerName,
            $providerUrl,
            DefinitionFields::additional(
                $data,
                ['type', 'version', 'title', 'html', 'width', 'height', 'provider_name', 'provider_url'],
            ),
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid oEmbed data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
