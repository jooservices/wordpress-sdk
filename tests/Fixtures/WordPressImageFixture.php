<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Fixtures;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Http\RestRootLocator;
use RuntimeException;

/** Creates a real image attachment for content tests until the media SDK client is implemented. */
final class WordPressImageFixture
{
    public static function upload(TestWordPress $fixture): int
    {
        $http = ClientBuilder::create()->withRedirects(false)->build();
        $root = (new RestRootLocator($http))->locate($fixture->url);
        $site = parse_url($fixture->url);
        $target = parse_url($root);
        if (
            $site === false || $target === false
            || ($site['scheme'] ?? null) !== ($target['scheme'] ?? null)
            || ($site['host'] ?? null) !== ($target['host'] ?? null)
            || ($site['port'] ?? null) !== ($target['port'] ?? null)
        ) {
            throw new RuntimeException('The image fixture REST root must stay on the disposable site origin.');
        }

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9JjAAAAABJRU5ErkJggg==',
            true,
        );
        $handle = curl_init($root . 'wp/v2/media');
        if ($handle === false) {
            throw new RuntimeException('Could not initialize image fixture upload.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $png,
            CURLOPT_HTTPHEADER => [
                'Content-Type: image/png',
                'Content-Disposition: attachment; filename="sdk-featured-' . bin2hex(random_bytes(4)) . '.png"',
            ],
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $fixture->user . ':' . $fixture->password,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if (!is_string($body)) {
            throw new RuntimeException('Image fixture upload failed before a response.');
        }
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || $status !== 201) {
            $code = is_array($decoded) && is_string($decoded['code'] ?? null) ? $decoded['code'] : 'unknown';
            throw new RuntimeException('WordPress rejected image fixture upload: ' . $code);
        }
        $id = $decoded['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new RuntimeException('WordPress returned no image fixture ID.');
        }

        return $id;
    }
}
