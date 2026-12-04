<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\UploadBodyFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final class UploadBodyFactoryTest extends TestCase
{
    public function testBinaryCopiesCurrentStreamRangeOnceAndRestoresCursor(): void
    {
        $source = (new Psr17Factory())->createStream('prefix-DATA');
        $source->seek(7);
        [$body, $boundary] = (new UploadBodyFactory())->build($source, 'ảnh.png', 'image/png', false);
        self::assertSame('', $boundary);
        self::assertSame('DATA', (string) $body);
        self::assertSame(7, $source->tell());
    }

    public function testMultipartFramesTheFileWithAUniqueBoundary(): void
    {
        $source = (new Psr17Factory())->createStream("A\x00B");
        [$body, $boundary] = (new UploadBodyFactory())->build($source, 'image.png', 'image/png', true);
        self::assertMatchesRegularExpression('~^joowp-[a-f0-9]{32}$~', $boundary);
        self::assertSame(
            '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="file"; filename="image.png"' . "\r\n"
            . 'Content-Type: image/png' . "\r\n\r\n"
            . "A\x00B\r\n--" . $boundary . "--\r\n",
            (string) $body,
        );
        self::assertSame(0, $source->tell());
    }

    public function testPartialDestinationWritesAreCompletedForBodyAndMultipartFraming(): void
    {
        $written = '';
        $body = $this->createMock(StreamInterface::class);
        $body->method('write')->willReturnCallback(static function (string $data) use (&$written): int {
            $count = min(2, strlen($data));
            $written .= substr($data, 0, $count);
            return $count;
        });
        $body->expects(self::once())->method('rewind');
        $factory = $this->createMock(StreamFactoryInterface::class);
        $factory->expects(self::once())->method('createStreamFromFile')
            ->with('php://temp/maxmemory:2097152', 'w+')->willReturn($body);
        [$result, $boundary] = (new UploadBodyFactory($factory))->build(
            (new Psr17Factory())->createStream('ABC'),
            'a.png',
            'image/png',
            true,
        );
        self::assertSame($body, $result);
        self::assertSame(
            '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="file"; filename="a.png"' . "\r\n"
            . 'Content-Type: image/png' . "\r\n\r\nABC\r\n--" . $boundary . "--\r\n",
            $written,
        );
    }

    public function testZeroDestinationProgressClosesBodyAndRestoresSourceCursor(): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->method('write')->willReturn(0);
        $body->expects(self::once())->method('close');
        $factory = $this->createMock(StreamFactoryInterface::class);
        $factory->expects(self::once())->method('createStreamFromFile')
            ->with('php://temp/maxmemory:2097152', 'w+')->willReturn($body);
        $source = (new Psr17Factory())->createStream('prefix-DATA');
        $source->seek(7);
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory($factory))->build($source, 'a.png', 'image/png', false),
            'wordpresssdk.upload.streamfailed',
        );
        self::assertSame(7, $source->tell());
    }

    public function testTemporaryBodySpillsBeyondMemoryThresholdWithoutTruncation(): void
    {
        $bytes = str_repeat('x', 2097153);
        [$body] = (new UploadBodyFactory())->build(
            (new Psr17Factory())->createStream($bytes),
            'large.png',
            'image/png',
            false,
        );
        self::assertSame(strlen($bytes), $body->getSize());
        self::assertSame($bytes, (string) $body);
    }

    public function testUnexpectedEmptyReadBeforeEofDoesNotUploadTruncatedFile(): void
    {
        $source = $this->createMock(\Psr\Http\Message\StreamInterface::class);
        $source->method('isSeekable')->willReturn(false);
        $source->method('eof')->willReturn(false);
        $source->expects(self::once())->method('read')->with(8192)->willReturn('');
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory())->build($source, 'image.png', 'image/png', false),
            'wordpresssdk.upload.streamfailed',
        );
    }

    public function testInvalidInputAndLimitFailBeforeTransport(): void
    {
        foreach (['', '../a.png', 'a;b.png', "a\nb.png", '"evil.png', str_repeat('a', 256), "\xFF"] as $name) {
            $this->assertSdkError(
                static fn() => (new UploadBodyFactory())->build(
                    (new Psr17Factory())->createStream('x'),
                    $name,
                    'image/png',
                    false,
                ),
                'wordpresssdk.request.invalid',
            );
        }
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory())->build(
                (new Psr17Factory())->createStream('x'),
                'a.png',
                "image/png\r\nX: 1",
                false,
            ),
            'wordpresssdk.request.invalid',
        );
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory())->build(
                (new Psr17Factory())->createStream('x'),
                'a.png',
                'image/png',
                false,
                0,
            ),
            'wordpresssdk.request.invalid',
        );
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory())->build(
                (new Psr17Factory())->createStream(''),
                'a.png',
                'image/png',
                false,
            ),
            'wordpresssdk.request.invalid',
        );
        $this->assertSdkError(
            static fn() => (new UploadBodyFactory())->build(
                (new Psr17Factory())->createStream('long'),
                'a.png',
                'image/png',
                false,
                2,
            ),
            'wordpresssdk.upload.toolarge',
        );
    }

    private function assertSdkError(callable $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
