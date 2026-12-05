<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A plugin record; context projections leave omitted fields null. */
final class PluginRecord extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly string $plugin,
        public readonly ?string $name,
        public readonly ?string $status,
        public readonly ?string $version,
        public readonly ?string $author,
        public readonly ?string $authorUri,
        public readonly ?string $pluginUri,
        public readonly ?string $textdomain,
        public readonly ?string $requiresWp,
        public readonly ?string $requiresPhp,
        public readonly ?bool $networkOnly,
        public readonly ?RawRenderedField $description,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $plugin = $data['plugin'] ?? null;
        if (! is_string($plugin) || $plugin === '') {
            throw self::invalid();
        }
        $description = $data['description'] ?? null;
        if ($description !== null && (! is_array($description) || array_is_list($description))) {
            throw self::invalid();
        }
        $status = DefinitionFields::text($data, 'status');
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw self::invalid();
        }

        return new self(
            $plugin,
            DefinitionFields::text($data, 'name'),
            $status,
            DefinitionFields::text($data, 'version'),
            DefinitionFields::text($data, 'author'),
            DefinitionFields::text($data, 'author_uri'),
            DefinitionFields::text($data, 'plugin_uri'),
            DefinitionFields::text($data, 'textdomain'),
            DefinitionFields::text($data, 'requires_wp'),
            DefinitionFields::text($data, 'requires_php'),
            DefinitionFields::flag($data, 'network_only'),
            $description === null ? null : RawRenderedField::fromWordPress($description),
            DefinitionFields::additional($data, [
                'plugin', 'name', 'status', 'version', 'author', 'author_uri', 'plugin_uri',
                'textdomain', 'requires_wp', 'requires_php', 'network_only', 'description',
            ]),
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid plugin data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
