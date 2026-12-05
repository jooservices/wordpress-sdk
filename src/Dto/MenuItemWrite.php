<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Write fields advertised by the stock wp/v2/menu-items endpoint. */
final class MenuItemWrite extends Dto
{
    /**
     * @param array<array-key, mixed>|string|null $title
     * @param array<array-key, mixed>|null $classes
     * @param array<array-key, mixed>|null $xfn
     * @param array<string, mixed>|null $meta
     * @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly string | array | null $title = null,
        public readonly ?string $type = null,
        public readonly ?string $object = null,
        public readonly ?int $objectId = null,
        public readonly ?string $url = null,
        public readonly ?int $menus = null,
        public readonly ?int $parent = null,
        public readonly ?int $menuOrder = null,
        public readonly ?string $status = null,
        public readonly ?string $description = null,
        public readonly ?string $attrTitle = null,
        public readonly ?array $classes = null,
        public readonly ?string $target = null,
        public readonly ?array $xfn = null,
        public readonly ?array $meta = null,
        public readonly array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        if (is_array($this->title) && (array_keys($this->title) !== ['raw'] || ! is_string($this->title['raw']))) {
            throw self::invalid('Menu item title object must contain one raw string.');
        }
        foreach (['classes' => $this->classes, 'xfn' => $this->xfn] as $name => $values) {
            if ($values === null) {
                continue;
            }
            if (! array_is_list($values)) {
                throw self::invalid('Menu item ' . $name . ' must be a list of strings.');
            }
            foreach ($values as $value) {
                if (! is_string($value)) {
                    throw self::invalid('Menu item ' . $name . ' must be a list of strings.');
                }
            }
        }
        $body = [];
        $fields = [
            'title' => $this->title, 'type' => $this->type, 'object' => $this->object,
            'object_id' => $this->objectId, 'url' => $this->url, 'menus' => $this->menus,
            'parent' => $this->parent, 'menu_order' => $this->menuOrder,
            'status' => $this->status, 'description' => $this->description,
            'attr_title' => $this->attrTitle, 'classes' => $this->classes,
            'target' => $this->target, 'xfn' => $this->xfn, 'meta' => $this->meta,
        ];
        foreach ($fields as $name => $value) {
            if ($value !== null) {
                $body[$name] = $value;
            }
        }
        foreach ($this->additional as $name => $value) {
            if (array_key_exists($name, $fields)) {
                throw self::invalid('A menu item field was supplied twice.');
            }
            $body[$name] = $value;
        }

        return $body;
    }

    private static function invalid(string $message): WordPressSdkException
    {
        return new WordPressSdkException($message, sdkCode: 'wordpresssdk.request.invalid');
    }
}
