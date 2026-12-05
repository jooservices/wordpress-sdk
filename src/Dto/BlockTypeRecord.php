<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Registered editor block metadata; nested schemas and extension fields stay intact. */
final class BlockTypeRecord extends Dto
{
    /** @param list<string>|null $allowedBlocks
     *  @param list<string>|null $ancestor
     *  @param array<string, mixed>|null $attributes
     *  @param array<string, mixed>|null $blockHooks
     *  @param list<string>|null $editorScriptHandles
     *  @param list<string>|null $editorStyleHandles
     *  @param array<string, mixed>|null $example
     *  @param list<string>|null $keywords
     *  @param list<string>|null $parent
     *  @param array<string, mixed>|null $providesContext
     *  @param list<string>|null $scriptHandles
     *  @param array<string, mixed>|null $selectors
     *  @param list<string>|null $styleHandles
     *  @param list<array<string, mixed>>|null $styles
     *  @param array<string, mixed>|null $supports
     *  @param list<string>|null $usesContext
     *  @param list<array<string, mixed>>|null $variations
     *  @param list<string>|null $viewScriptHandles
     *  @param list<string>|null $viewScriptModuleIds
     *  @param list<string>|null $viewStyleHandles
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly string $name,
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?string $category,
        public readonly ?string $icon,
        public readonly ?int $apiVersion,
        public readonly ?bool $isDynamic,
        public readonly ?array $attributes,
        public readonly ?array $supports,
        public readonly ?array $allowedBlocks,
        public readonly ?array $ancestor,
        public readonly ?array $parent,
        public readonly ?array $keywords,
        public readonly ?array $usesContext,
        public readonly ?array $styles,
        public readonly ?array $variations,
        public readonly ?array $blockHooks,
        public readonly ?array $providesContext,
        public readonly ?array $selectors,
        public readonly ?array $example,
        public readonly ?string $textdomain,
        public readonly ?string $script,
        public readonly ?string $editorScript,
        public readonly ?string $viewScript,
        public readonly ?string $style,
        public readonly ?string $editorStyle,
        public readonly ?array $scriptHandles,
        public readonly ?array $editorScriptHandles,
        public readonly ?array $viewScriptHandles,
        public readonly ?array $viewScriptModuleIds,
        public readonly ?array $styleHandles,
        public readonly ?array $editorStyleHandles,
        public readonly ?array $viewStyleHandles,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $name = $data['name'] ?? null;
        if (! is_string($name) || preg_match('~^[A-Za-z0-9_-]+/[A-Za-z0-9_-]+$~D', $name) !== 1) {
            throw self::invalid();
        }
        $apiVersion = null;
        if (array_key_exists('api_version', $data)) {
            $value = $data['api_version'];
            if (! is_int($value)) {
                throw self::invalid();
            }
            $apiVersion = $value;
        }
        return new self(
            $name,
            DefinitionFields::text($data, 'title'),
            DefinitionFields::text($data, 'description'),
            self::nullableText($data, 'category'),
            self::nullableText($data, 'icon'),
            $apiVersion,
            DefinitionFields::flag($data, 'is_dynamic'),
            self::nullableMap($data, 'attributes'),
            DefinitionFields::map($data, 'supports'),
            self::nullableStrings($data, 'allowed_blocks'),
            self::nullableStrings($data, 'ancestor'),
            self::nullableStrings($data, 'parent'),
            DefinitionFields::strings($data, 'keywords'),
            DefinitionFields::strings($data, 'uses_context'),
            self::objectList($data, 'styles'),
            self::objectList($data, 'variations'),
            DefinitionFields::map($data, 'block_hooks'),
            DefinitionFields::map($data, 'provides_context'),
            DefinitionFields::map($data, 'selectors'),
            self::nullableMap($data, 'example'),
            self::nullableText($data, 'textdomain'),
            self::nullableText($data, 'script'),
            self::nullableText($data, 'editor_script'),
            self::nullableText($data, 'view_script'),
            self::nullableText($data, 'style'),
            self::nullableText($data, 'editor_style'),
            DefinitionFields::strings($data, 'script_handles'),
            DefinitionFields::strings($data, 'editor_script_handles'),
            DefinitionFields::strings($data, 'view_script_handles'),
            DefinitionFields::strings($data, 'view_script_module_ids'),
            DefinitionFields::strings($data, 'style_handles'),
            DefinitionFields::strings($data, 'editor_style_handles'),
            DefinitionFields::strings($data, 'view_style_handles'),
            DefinitionFields::additional($data, [
                'name', 'title', 'description', 'category', 'icon', 'api_version', 'is_dynamic',
                'attributes', 'supports', 'allowed_blocks', 'ancestor', 'parent', 'keywords',
                'uses_context', 'styles', 'variations', 'block_hooks', 'provides_context',
                'selectors', 'example', 'textdomain', 'script', 'editor_script', 'view_script',
                'style', 'editor_style', 'script_handles', 'editor_script_handles',
                'view_script_handles', 'view_script_module_ids', 'style_handles',
                'editor_style_handles', 'view_style_handles',
            ]),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function nullableText(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        return DefinitionFields::text($data, $key);
    }

    /** @param array<array-key, mixed> $data
     *  @return array<string, mixed>|null
     */
    private static function nullableMap(array $data, string $key): ?array
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        return DefinitionFields::map($data, $key);
    }

    /** @param array<array-key, mixed> $data
     *  @return list<string>|null
     */
    private static function nullableStrings(array $data, string $key): ?array
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        return DefinitionFields::strings($data, $key);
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
            'WordPress returned invalid block type data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
