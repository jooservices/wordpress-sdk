<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Stock widget write fields; instance must contain raw or encoded plus hash. */
final class WidgetWrite extends Dto
{
    /** @param array<string, mixed>|null $instance
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?string $idBase = null,
        public readonly ?string $sidebar = null,
        public readonly ?array $instance = null,
        public readonly ?string $formData = null,
        public readonly ?string $id = null,
        public readonly array $additional = [],
    ) {
    }

    /** @param array<string, mixed> $settings */
    public static function raw(string $idBase, string $sidebar, array $settings): self
    {
        return new self(idBase: $idBase, sidebar: $sidebar, instance: ['raw' => $settings]);
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        foreach ([$this->idBase, $this->id] as $identifier) {
            if ($identifier !== null && preg_match('/^[A-Za-z0-9_-]+$/D', $identifier) !== 1) {
                throw self::invalid('Invalid widget identifier.');
            }
        }
        if ($this->instance !== null && $this->formData !== null) {
            throw self::invalid('Supply widget instance or form_data, not both.');
        }
        if ($this->instance !== null && ! self::validInstance($this->instance)) {
            throw self::invalid('Widget instance needs raw settings or encoded data and hash.');
        }
        $fields = [
            'id_base' => $this->idBase, 'sidebar' => $this->sidebar,
            'instance' => $this->instance, 'form_data' => $this->formData, 'id' => $this->id,
        ];
        $body = [];
        foreach ($fields as $name => $value) {
            if ($value !== null) {
                $body[$name] = $value;
            }
        }
        foreach ($this->additional as $name => $value) {
            if (array_key_exists($name, $fields)) {
                throw self::invalid('A widget field was supplied twice.');
            }
            $body[$name] = $value;
        }
        return $body;
    }

    /** @param array<string, mixed> $instance */
    private static function validInstance(array $instance): bool
    {
        $raw = $instance['raw'] ?? null;
        if (is_array($raw) && ($raw === [] || ! array_is_list($raw))) {
            return ! array_key_exists('encoded', $instance) && ! array_key_exists('hash', $instance);
        }
        return is_string($instance['encoded'] ?? null) && is_string($instance['hash'] ?? null);
    }

    private static function invalid(string $message): WordPressSdkException
    {
        return new WordPressSdkException($message, sdkCode: 'wordpresssdk.request.invalid');
    }
}
