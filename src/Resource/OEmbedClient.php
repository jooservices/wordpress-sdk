<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Dto\OEmbedResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** JSON oEmbed for a WordPress resource URL. */
final readonly class OEmbedClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function embed(string $url, ?int $maxWidth = null): OEmbedResult
    {
        $data = $this->site->read('oembed/1.0/embed', self::params($url, $maxWidth, 'json'))->data;
        if (! is_array($data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid oEmbed data.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return OEmbedResult::fromWordPress($data);
    }

    /** Return WordPress's XML representation without modifying its markup. */
    public function embedXml(string $url, ?int $maxWidth = null): HttpResult
    {
        $result = $this->site->request('GET', 'oembed/1.0/embed', self::params($url, $maxWidth, 'xml'));
        $headers = array_change_key_case($result->headers, CASE_LOWER);
        $contentType = strtolower($headers['content-type'][0] ?? '');
        if (
            ! str_starts_with($contentType, 'text/xml;')
            || ! str_contains($result->body, '<oembed>')
            || ! str_contains($result->body, '</oembed>')
        ) {
            throw new WordPressSdkException(
                'WordPress returned invalid oEmbed XML.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return $result;
    }

    /** @return array{url: string, format: string, maxwidth?: int} */
    private static function params(string $url, ?int $maxWidth, string $format): array
    {
        $parts = parse_url($url);
        if (
            filter_var($url, FILTER_VALIDATE_URL) === false
            || ! is_array($parts)
            || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            throw new WordPressSdkException(
                'oEmbed URL must be HTTP or HTTPS.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        if ($maxWidth !== null && $maxWidth < 1) {
            throw new WordPressSdkException('oEmbed width must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }

        $query = ['url' => $url, 'format' => $format];
        if ($maxWidth !== null) {
            $query['maxwidth'] = $maxWidth;
        }
        return $query;
    }
}
