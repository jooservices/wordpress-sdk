<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Stock widget response fields; sparse reads may omit every field except the requested ones. */
final class WidgetRecord extends Dto
{
    /** @param array<string, mixed>|null $instance
     *  @param array<string, mixed> $additional
     */
    private function __construct(
        public readonly ?string $id,
        public readonly ?string $idBase,
        public readonly ?string $sidebar,
        public readonly ?string $rendered,
        public readonly ?string $renderedForm,
        public readonly ?array $instance,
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
        return new self(
            $id ?? $expectedId,
            DefinitionFields::text($data, 'id_base'),
            DefinitionFields::text($data, 'sidebar'),
            DefinitionFields::text($data, 'rendered'),
            self::nullableText($data, 'rendered_form'),
            self::instance($data),
            DefinitionFields::additional($data, ['id', 'id_base', 'sidebar', 'rendered', 'rendered_form', 'instance']),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function nullableText(array $data, string $field): ?string
    {
        return ($data[$field] ?? null) === null ? null : DefinitionFields::text($data, $field);
    }

    /** @param array<array-key, mixed> $data
     *  @return array<string, mixed>|null
     */
    private static function instance(array $data): ?array
    {
        if (($data['instance'] ?? null) === null) {
            return null;
        }
        /** @var array<string, mixed> $instance Field presence was checked above. */
        $instance = DefinitionFields::map($data, 'instance');
        foreach (['encoded', 'hash'] as $field) {
            if (array_key_exists($field, $instance) && ! is_string($instance[$field])) {
                throw DefinitionFields::invalid();
            }
        }
        $raw = $instance['raw'] ?? null;
        if ($raw !== null && (! is_array($raw) || ($raw !== [] && array_is_list($raw)))) {
            throw DefinitionFields::invalid();
        }
        return $instance;
    }
}
