<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** REST-exposed site settings. Absent fields stay null; extension fields stay in additional. */
final class SiteSettings extends Dto
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?string $url,
        public readonly ?string $email,
        public readonly ?string $timezone,
        public readonly ?string $dateFormat,
        public readonly ?string $timeFormat,
        public readonly ?int $startOfWeek,
        public readonly ?string $language,
        public readonly ?bool $useSmilies,
        public readonly ?int $defaultCategory,
        public readonly ?string $defaultPostFormat,
        public readonly ?int $postsPerPage,
        public readonly ?string $showOnFront,
        public readonly ?int $pageOnFront,
        public readonly ?int $pageForPosts,
        public readonly ?string $defaultPingStatus,
        public readonly ?string $defaultCommentStatus,
        public readonly ?int $siteLogo,
        public readonly ?int $siteIcon,
        public readonly array $additional,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        return new self(
            self::text($data, 'title'),
            self::text($data, 'description'),
            self::text($data, 'url'),
            self::text($data, 'email'),
            self::text($data, 'timezone'),
            self::text($data, 'date_format'),
            self::text($data, 'time_format'),
            self::number($data, 'start_of_week'),
            self::text($data, 'language'),
            self::flag($data, 'use_smilies'),
            self::number($data, 'default_category'),
            self::text($data, 'default_post_format'),
            self::number($data, 'posts_per_page'),
            self::text($data, 'show_on_front'),
            self::number($data, 'page_on_front'),
            self::number($data, 'page_for_posts'),
            self::text($data, 'default_ping_status'),
            self::text($data, 'default_comment_status'),
            self::number($data, 'site_logo'),
            self::number($data, 'site_icon'),
            DefinitionFields::additional($data, [
                'title', 'description', 'url', 'email', 'timezone', 'date_format', 'time_format',
                'start_of_week', 'language', 'use_smilies', 'default_category', 'default_post_format',
                'posts_per_page', 'show_on_front', 'page_on_front', 'page_for_posts',
                'default_ping_status', 'default_comment_status', 'site_logo', 'site_icon',
            ]),
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        if (! is_string($data[$key])) {
            throw self::invalid();
        }
        return $data[$key];
    }

    /** @param array<array-key, mixed> $data */
    private static function number(array $data, string $key): ?int
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        if (! is_int($data[$key])) {
            throw self::invalid();
        }
        return $data[$key];
    }

    /** @param array<array-key, mixed> $data */
    private static function flag(array $data, string $key): ?bool
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        if (! is_bool($data[$key])) {
            throw self::invalid();
        }
        return $data[$key];
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid site settings.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
