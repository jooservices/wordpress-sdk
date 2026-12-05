<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Stock sidebar writes accept ordered widget IDs; registrations are read-only. */
final class SidebarWrite extends Dto
{
    /** @param array<array-key, mixed>|null $widgets
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?array $widgets = null,
        public readonly array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        if (array_key_exists('widgets', $this->additional)) {
            throw self::invalid();
        }
        $body = $this->additional;
        if ($this->widgets !== null) {
            if (! array_is_list($this->widgets)) {
                throw self::invalid();
            }
            foreach ($this->widgets as $widget) {
                if (! is_string($widget) || preg_match('/^[A-Za-z0-9_-]+$/D', $widget) !== 1) {
                    throw self::invalid();
                }
            }
            if (count(array_unique($this->widgets)) !== count($this->widgets)) {
                throw self::invalid();
            }
            $body['widgets'] = $this->widgets;
        }
        return $body;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid sidebar widget IDs or duplicate field.',
            sdkCode: 'wordpresssdk.request.invalid',
        );
    }
}
