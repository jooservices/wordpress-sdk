<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Stock sidebar response; sparse projections may omit individual fields. */
final class SidebarRecord extends Dto
{
    /** @param list<string|array<string, mixed>>|null $widgets
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly ?string $id,
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly ?string $cssClass,
        public readonly ?string $status,
        public readonly ?array $widgets,
        public readonly ?string $beforeWidget,
        public readonly ?string $afterWidget,
        public readonly ?string $beforeTitle,
        public readonly ?string $afterTitle,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, ?string $expectedId = null): self
    {
        $id = DefinitionFields::text($data, 'id');
        if (
            $id !== null
            && (preg_match('/^[A-Za-z0-9_-]+$/D', $id) !== 1 || ($expectedId !== null && $id !== $expectedId))
        ) {
            throw DefinitionFields::invalid();
        }
        $status = DefinitionFields::text($data, 'status');
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw DefinitionFields::invalid();
        }
        return new self(
            $id ?? $expectedId,
            DefinitionFields::text($data, 'name'),
            DefinitionFields::text($data, 'description'),
            DefinitionFields::text($data, 'class'),
            $status,
            self::widgets($data),
            DefinitionFields::text($data, 'before_widget'),
            DefinitionFields::text($data, 'after_widget'),
            DefinitionFields::text($data, 'before_title'),
            DefinitionFields::text($data, 'after_title'),
            DefinitionFields::additional($data, [
                'id', 'name', 'description', 'class', 'status', 'widgets',
                'before_widget', 'after_widget', 'before_title', 'after_title',
            ]),
        );
    }

    /** @param array<array-key, mixed> $data
     *  @return list<string|array<string, mixed>>|null
     */
    private static function widgets(array $data): ?array
    {
        if (! array_key_exists('widgets', $data)) {
            return null;
        }
        $widgets = $data['widgets'];
        if (! is_array($widgets) || ! array_is_list($widgets)) {
            throw DefinitionFields::invalid();
        }
        $result = [];
        foreach ($widgets as $widget) {
            if (is_string($widget) && preg_match('/^[A-Za-z0-9_-]+$/D', $widget) === 1) {
                $result[] = $widget;
                continue;
            }
            if (! is_array($widget) || ($widget !== [] && array_is_list($widget))) {
                throw DefinitionFields::invalid();
            }
            $object = [];
            foreach ($widget as $key => $value) {
                if (! is_string($key)) {
                    throw DefinitionFields::invalid();
                }
                $object[$key] = $value;
            }
            $result[] = $object;
        }
        return $result;
    }
}
