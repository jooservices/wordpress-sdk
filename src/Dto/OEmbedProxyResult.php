<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Complete JSON result of WordPress's authenticated oEmbed proxy. */
final class OEmbedProxyResult extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly string $html,
        public readonly ?string $providerName,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        if ($data === [] || array_is_list($data) || ! is_string($data['html'] ?? null)) {
            throw self::invalid();
        }
        $providerName = $data['provider_name'] ?? null;
        if ($providerName !== null && ! is_string($providerName)) {
            throw self::invalid();
        }
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }

        return new self($data['html'], $providerName, $data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid oEmbed proxy data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
