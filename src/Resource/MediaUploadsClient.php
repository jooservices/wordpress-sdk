<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\MediaRecord;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Http\UploadBodyFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\StreamInterface;

/** Creates attachments from bytes, streams or a WordPress-fetched URL. */
final readonly class MediaUploadsClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function uploadStream(
        StreamInterface $source,
        string $filename,
        string $mimeType,
        ?MediaWrite $metadata = null,
        bool $multipart = false,
        ?int $maxBytes = null,
    ): MediaRecord {
        [$body, $boundary] = (new UploadBodyFactory())->build($source, $filename, $mimeType, $multipart, $maxBytes);
        $headers = $multipart
            ? ['Content-Type' => 'multipart/form-data; boundary=' . $boundary]
            : [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ];
        $response = ApiResponse::fromHttpResult($this->site->requestStream(
            'POST',
            'wp/v2/media',
            $body,
            $headers,
            $metadata?->toBody() ?? [],
        ));
        if (! is_array($response->data)) {
            throw new WordPressSdkException('Invalid upload response.', sdkCode: 'wordpresssdk.response.invalid');
        }
        return MediaRecord::fromWordPress($response->data);
    }

    public function uploadBytes(
        string $bytes,
        string $filename,
        string $mimeType,
        ?MediaWrite $metadata = null,
        bool $multipart = false,
        ?int $maxBytes = null,
    ): MediaRecord {
        return $this->uploadStream(
            (new Psr17Factory())->createStream($bytes),
            $filename,
            $mimeType,
            $metadata,
            $multipart,
            $maxBytes,
        );
    }

    /** WordPress 7.1+ can fetch a remote asset by URL when the site permits that host. */
    public function createFromUrl(string $url, ?MediaWrite $metadata = null): MediaRecord
    {
        $parts = parse_url($url);
        if (
            $parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || ! is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1
        ) {
            throw new WordPressSdkException('Invalid media source URL.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $fields = $metadata?->toBody() ?? [];
        if (array_key_exists('url', $fields)) {
            throw new WordPressSdkException('Duplicate media URL field.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $create = ['url' => $url];
        if (isset($fields['post'])) {
            $create['post'] = $fields['post'];
        }
        $result = $this->site->request('POST', 'wp/v2/media', body: $create);
        $response = ApiResponse::fromHttpResult($result);
        if (! is_array($response->data)) {
            throw new WordPressSdkException('Invalid upload response.', sdkCode: 'wordpresssdk.response.invalid');
        }
        $record = MediaRecord::fromWordPress($response->data);
        // Core's URL sideload path applies the parent, but ignores other media fields.
        if ($metadata === null || $fields === []) {
            return $record;
        }
        try {
            return $this->site->media()->update($record->id, $metadata);
        } catch (WordPressSdkException $error) {
            // A created attachment may remain when the follow-up metadata update fails.
            throw $error->withContext(['attachment_id' => $record->id]);
        }
    }
}
