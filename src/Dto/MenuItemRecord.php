<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A nav_menu_item response with its relationship and rendering fields typed. */
final class MenuItemRecord extends Dto
{
    /**
     * @param list<string>|null $classes
     * @param list<string>|null $xfn
     * @param array<array-key, mixed>|null $meta
     * @param array<array-key, mixed> $additional
     */
    private function __construct(
        public readonly int $id,
        public readonly RawRenderedField | string | null $title,
        public readonly ?string $type,
        public readonly ?string $typeLabel,
        public readonly ?string $object,
        public readonly ?int $objectId,
        public readonly ?string $url,
        public readonly ?int $menus,
        public readonly ?int $parent,
        public readonly ?int $menuOrder,
        public readonly ?string $status,
        public readonly ?string $description,
        public readonly ?string $attrTitle,
        public readonly ?array $classes,
        public readonly ?string $target,
        public readonly ?array $xfn,
        public readonly ?array $meta,
        public readonly ?bool $invalid,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_int($id) || $id < 1) {
            throw self::invalidResponse();
        }
        $title = $data['title'] ?? null;
        if (is_array($title)) {
            if ($title !== [] && array_is_list($title)) {
                throw self::invalidResponse();
            }
            $title = RawRenderedField::fromWordPress($title);
        } elseif ($title !== null && ! is_string($title)) {
            throw self::invalidResponse();
        }
        $meta = $data['meta'] ?? null;
        if ($meta !== null && ! is_array($meta)) {
            throw self::invalidResponse();
        }
        $invalid = $data['invalid'] ?? null;
        if ($invalid !== null && ! is_bool($invalid)) {
            throw self::invalidResponse();
        }
        return new self(
            $id,
            $title,
            self::string($data, 'type'),
            self::string($data, 'type_label'),
            self::string($data, 'object'),
            self::integer($data, 'object_id'),
            self::string($data, 'url'),
            self::integer($data, 'menus'),
            self::integer($data, 'parent'),
            self::integer($data, 'menu_order'),
            self::string($data, 'status'),
            self::string($data, 'description'),
            self::string($data, 'attr_title'),
            self::strings($data, 'classes'),
            self::string($data, 'target'),
            self::strings($data, 'xfn'),
            $meta,
            $invalid,
            array_diff_key($data, array_flip([
                'id', 'title', 'type', 'type_label', 'object', 'object_id', 'url',
                'menus', 'parent', 'menu_order', 'status', 'description', 'attr_title',
                'classes', 'target', 'xfn', 'meta', 'invalid',
            ])),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function string(array $data, string $name): ?string
    {
        if (! array_key_exists($name, $data)) {
            return null;
        }
        if (! is_string($data[$name])) {
            throw self::invalidResponse();
        }
        return $data[$name];
    }

    /** @param array<array-key, mixed> $data */
    private static function integer(array $data, string $name): ?int
    {
        if (! array_key_exists($name, $data)) {
            return null;
        }
        if (! is_int($data[$name])) {
            throw self::invalidResponse();
        }
        return $data[$name];
    }

    /** @param array<array-key, mixed> $data
     *  @return list<string>|null
     */
    private static function strings(array $data, string $name): ?array
    {
        if (! array_key_exists($name, $data)) {
            return null;
        }
        $values = $data[$name];
        if (! is_array($values) || ! array_is_list($values)) {
            throw self::invalidResponse();
        }
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw self::invalidResponse();
            }
        }
        return $values;
    }

    private static function invalidResponse(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid menu item data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
