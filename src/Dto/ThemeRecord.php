<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Installed theme metadata; omitted context fields remain null. */
final class ThemeRecord extends Dto
{
    /** @param array<string, mixed>|null $tags
     *  @param array<string, mixed>|null $themeSupports
     *  @param list<array<string, mixed>>|null $defaultTemplateTypes
     *  @param list<array<string, mixed>>|null $defaultTemplatePartAreas
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly string $stylesheet,
        public readonly ?RawRenderedField $name,
        public readonly ?RawRenderedField $description,
        public readonly ?RawRenderedField $author,
        public readonly ?RawRenderedField $authorUri,
        public readonly ?RawRenderedField $themeUri,
        public readonly ?array $tags,
        public readonly ?array $themeSupports,
        public readonly ?array $defaultTemplateTypes,
        public readonly ?array $defaultTemplatePartAreas,
        public readonly ?string $status,
        public readonly ?string $version,
        public readonly ?string $template,
        public readonly ?string $templateUri,
        public readonly ?string $stylesheetUri,
        public readonly ?string $screenshot,
        public readonly ?string $textdomain,
        public readonly ?string $requiresWp,
        public readonly ?string $requiresPhp,
        public readonly ?bool $isBlockTheme,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $stylesheet = $data['stylesheet'] ?? null;
        if (! is_string($stylesheet) || $stylesheet === '') {
            throw self::invalid();
        }
        $status = DefinitionFields::text($data, 'status');
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw self::invalid();
        }
        $tags = DefinitionFields::map($data, 'tags');
        if ($tags !== null) {
            if (array_key_exists('raw', $tags) && (! is_array($tags['raw']) || ! array_is_list($tags['raw']))) {
                throw self::invalid();
            }
            foreach ($tags['raw'] ?? [] as $tag) {
                if (! is_string($tag)) {
                    throw self::invalid();
                }
            }
            if (array_key_exists('rendered', $tags) && ! is_string($tags['rendered'])) {
                throw self::invalid();
            }
        }
        return new self(
            $stylesheet,
            self::textField($data, 'name'),
            self::textField($data, 'description'),
            self::textField($data, 'author'),
            self::textField($data, 'author_uri'),
            self::textField($data, 'theme_uri'),
            $tags,
            DefinitionFields::map($data, 'theme_supports'),
            self::objectList($data, 'default_template_types'),
            self::objectList($data, 'default_template_part_areas'),
            $status,
            DefinitionFields::text($data, 'version'),
            DefinitionFields::text($data, 'template'),
            DefinitionFields::text($data, 'template_uri'),
            DefinitionFields::text($data, 'stylesheet_uri'),
            DefinitionFields::text($data, 'screenshot'),
            DefinitionFields::text($data, 'textdomain'),
            DefinitionFields::text($data, 'requires_wp'),
            DefinitionFields::text($data, 'requires_php'),
            DefinitionFields::flag($data, 'is_block_theme'),
            DefinitionFields::additional($data, [
                'stylesheet', 'name', 'description', 'author', 'author_uri', 'theme_uri', 'tags',
                'theme_supports', 'default_template_types', 'default_template_part_areas',
                'status', 'version', 'template', 'template_uri', 'stylesheet_uri', 'screenshot',
                'textdomain', 'requires_wp', 'requires_php', 'is_block_theme',
            ]),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function textField(array $data, string $key): ?RawRenderedField
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid();
        }
        return RawRenderedField::fromWordPress($value);
    }

    /** @param array<array-key, mixed> $data
     *  @return list<array<string, mixed>>|null
     */
    private static function objectList(array $data, string $key): ?array
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalid();
        }
        $records = [];
        foreach ($value as $item) {
            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                throw self::invalid();
            }
            $record = [];
            foreach ($item as $field => $entry) {
                if (! is_string($field)) {
                    throw self::invalid();
                }
                $record[$field] = $entry;
            }
            $records[] = $record;
        }
        return $records;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid theme data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
