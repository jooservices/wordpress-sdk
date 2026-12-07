<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Preserve WordPress's literal double-slash template ID separator. @internal */
final class TemplatePath
{
    public static function id(string $id): string
    {
        if (preg_match('~^[\pL\pN._-]+(?:/[\pL\pN._-]+)?//[\pL\pN._-]+$~uD', $id) !== 1) {
            throw new WordPressSdkException('Invalid template ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $parts = explode('/', $id);
        if (in_array('.', $parts, true) || in_array('..', $parts, true)) {
            throw new WordPressSdkException('Invalid template ID.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return implode('/', array_map(rawurlencode(...), $parts));
    }
}
