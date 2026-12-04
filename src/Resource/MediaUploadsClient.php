<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\MediaRecord;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Http\UploadBodyFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\StreamInterface;

/** Creates attachments from bytes, streams or a WordPress-fetched URL. */
final readonly class MediaUploadsClient
{
    public function __construct(private RequestExecutor $executor)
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
        $response = $this->executor->requestStream(
            'POST',
            'wp/v2/media',
            $body,
            $headers,
            $metadata?->toBody() ?? [],
        );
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
        ) {
            throw new WordPressSdkException('Invalid media source URL.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $fields = $metadata?->toBody() ?? [];
        if (array_key_exists('url', $fields)) {
            throw new WordPressSdkException('Duplicate media URL field.', sdkCode: 'wordpresssdk.request.invalid');
        }
        $response = $this->executor->request('POST', 'wp/v2/media', body: ['url' => $url] + $fields);
        if (! is_array($response->data)) {
            throw new WordPressSdkException('Invalid upload response.', sdkCode: 'wordpresssdk.response.invalid');
        }
        return MediaRecord::fromWordPress($response->data);
    }
}
