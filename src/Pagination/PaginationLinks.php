<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Pagination;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Extracts page numbers only; a Link URL is never followed as a request target. */
final class PaginationLinks
{
    public static function page(ApiResponse $response, string $relation): ?int
    {
        foreach ($response->headerValues('Link') as $value) {
            preg_match_all('~<([^>]+)>\s*;\s*([^,]+)~', $value, $links, PREG_SET_ORDER);
            foreach ($links as $link) {
                $pattern = '~(?:^|;)\s*rel\s*=\s*"?' . preg_quote($relation, '~') . '"?(?:\s*;|\s*$)~i';
                if (! preg_match($pattern, $link[2])) {
                    continue;
                }
                $query = parse_url($link[1], PHP_URL_QUERY);
                if (! is_string($query)) {
                    throw self::invalid();
                }
                parse_str($query, $parameters);
                $page = $parameters['page'] ?? null;
                if (! is_string($page) || preg_match('/^[0-9]+$/D', $page) !== 1) {
                    throw self::invalid();
                }
                $validated = filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (! is_int($validated)) {
                    throw self::invalid();
                }

                return $validated;
            }
        }

        return null;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an invalid pagination link.',
            sdkCode: 'wordpresssdk.pagination.invalid',
        );
    }
}
