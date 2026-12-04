<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;

/** Copies one caller stream into an owned, seekable request body. */
final readonly class UploadBodyFactory
{
    public function __construct(private StreamFactoryInterface $streams = new Psr17Factory())
    {
    }

    /** @return array{StreamInterface, string} */
    public function build(
        StreamInterface $source,
        string $filename,
        string $mimeType,
        bool $multipart,
        ?int $maxBytes = null,
    ): array {
        self::validate($filename, $mimeType, $maxBytes);
        $boundary = $multipart ? 'joowp-' . bin2hex(random_bytes(16)) : '';
        $body = $this->streams->createStreamFromFile('php://temp/maxmemory:2097152', 'w+');

        try {
            if ($multipart) {
                self::writeAll($body, self::multipartStart($boundary, $filename, $mimeType));
            }
            self::copySource($source, $body, $maxBytes);
            if ($multipart) {
                self::writeAll($body, "\r\n--" . $boundary . "--\r\n");
            }
            $body->rewind();

            return [$body, $boundary];
        } catch (Throwable $error) {
            $body->close();
            throw $error;
        }
    }

    private static function writeAll(StreamInterface $body, string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = $body->write(substr($data, $offset));
            if ($written < 1 || $written > $length - $offset) {
                throw new WordPressSdkException(
                    'Upload body could not be written completely.',
                    sdkCode: 'wordpresssdk.upload.streamfailed',
                );
            }
            $offset += $written;
        }
    }

    private static function multipartStart(string $boundary, string $filename, string $mimeType): string
    {
        return '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="file"; filename="' . $filename . '"' . "\r\n"
            . 'Content-Type: ' . $mimeType . "\r\n\r\n";
    }

    private static function copySource(StreamInterface $source, StreamInterface $body, ?int $maxBytes): void
    {
        $position = $source->isSeekable() ? $source->tell() : null;
        $bytes = 0;
        try {
            do {
                $chunk = $source->read(8192);
                if ($chunk === '') {
                    if ($source->eof()) {
                        break;
                    }
                    throw new WordPressSdkException(
                        'Upload stream stopped before EOF.',
                        sdkCode: 'wordpresssdk.upload.streamfailed',
                    );
                }
                $bytes += strlen($chunk);
                if ($maxBytes !== null && $bytes > $maxBytes) {
                    throw new WordPressSdkException(
                        'Upload exceeds the configured byte limit.',
                        sdkCode: 'wordpresssdk.upload.toolarge',
                    );
                }
                self::writeAll($body, $chunk);
            } while (! $source->eof());
        } finally {
            if ($position !== null) {
                $source->seek($position);
            }
        }
        if ($bytes === 0) {
            throw new WordPressSdkException('Upload stream is empty.', sdkCode: 'wordpresssdk.request.invalid');
        }
    }

    private static function validate(string $filename, string $mimeType, ?int $maxBytes): void
    {
        if (
            $filename === '' || strlen($filename) > 255 || trim($filename) !== $filename
            || preg_match('//u', $filename) !== 1
            || preg_match('~[\\\\/;"\x00-\x1F\x7F]~', $filename) === 1
            || in_array($filename, ['.', '..'], true)
        ) {
            throw new WordPressSdkException('Invalid upload filename.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if (preg_match('~^[A-Za-z0-9!#$&^_.+-]+/[A-Za-z0-9!#$&^_.+-]+$~', $mimeType) !== 1) {
            throw new WordPressSdkException('Invalid upload MIME type.', sdkCode: 'wordpresssdk.request.invalid');
        }
        if ($maxBytes !== null && $maxBytes < 1) {
            throw new WordPressSdkException(
                'Upload byte limit must be positive.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
    }
}
