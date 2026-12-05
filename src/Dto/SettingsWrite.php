<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Sparse REST settings changes; additional holds plugin fields or explicit core nulls. */
final class SettingsWrite extends Dto
{
    private const FIELDS = [
        'title' => 'title', 'description' => 'description', 'url' => 'url', 'email' => 'email',
        'timezone' => 'timezone', 'date_format' => 'dateFormat', 'time_format' => 'timeFormat',
        'start_of_week' => 'startOfWeek', 'language' => 'language', 'use_smilies' => 'useSmilies',
        'default_category' => 'defaultCategory', 'default_post_format' => 'defaultPostFormat',
        'posts_per_page' => 'postsPerPage', 'show_on_front' => 'showOnFront',
        'page_on_front' => 'pageOnFront', 'page_for_posts' => 'pageForPosts',
        'default_ping_status' => 'defaultPingStatus', 'default_comment_status' => 'defaultCommentStatus',
        'site_logo' => 'siteLogo', 'site_icon' => 'siteIcon',
    ];

    /** @param array<array-key, mixed> $additional; runtime rejects numeric keys. */
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $description = null,
        public readonly ?string $url = null,
        public readonly ?string $email = null,
        public readonly ?string $timezone = null,
        public readonly ?string $dateFormat = null,
        public readonly ?string $timeFormat = null,
        public readonly ?int $startOfWeek = null,
        public readonly ?string $language = null,
        public readonly ?bool $useSmilies = null,
        public readonly ?int $defaultCategory = null,
        public readonly ?string $defaultPostFormat = null,
        public readonly ?int $postsPerPage = null,
        public readonly ?string $showOnFront = null,
        public readonly ?int $pageOnFront = null,
        public readonly ?int $pageForPosts = null,
        public readonly ?string $defaultPingStatus = null,
        public readonly ?string $defaultCommentStatus = null,
        public readonly ?int $siteLogo = null,
        public readonly ?int $siteIcon = null,
        public readonly array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        $body = [];
        foreach (self::FIELDS as $field => $property) {
            $value = $this->{$property};
            if ($value !== null) {
                $body[$field] = $value;
            }
        }
        foreach ($this->additional as $field => $value) {
            if (
                ! is_string($field) || $field === '' || array_key_exists($field, $body)
                || (array_key_exists($field, self::FIELDS) && $value !== null)
            ) {
                throw new WordPressSdkException(
                    'Invalid or duplicate settings field.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            $body[$field] = $value;
        }
        if ($body === []) {
            throw new WordPressSdkException(
                'A settings change must contain at least one field.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return $body;
    }
}
