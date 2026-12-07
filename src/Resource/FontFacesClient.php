<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\Client\Request\MultipartPart;
use JOOservices\Client\Request\MultipartStream;
use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\FontFaceDeletion;
use JOOservices\WordPressSdk\Dto\FontFaceRecord;
use JOOservices\WordPressSdk\Dto\FontFaceWrite;
use JOOservices\WordPressSdk\Dto\Page;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\UploadBodyFactory;
use JOOservices\WordPressSdk\SiteClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\StreamInterface;

/** Stock child font faces under a WordPress font family. */
final readonly class FontFacesClient
{
    private const MIMES = [
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
    ];

    private string $route;

    public function __construct(private SiteClient $site, public int $familyId)
    {
        if ($familyId < 1) {
            throw new WordPressSdkException(
                'Font-family ID must be positive.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $this->route = 'wp/v2/font-families/' . $familyId . '/font-faces';
    }

    /** @param array<string, mixed> $filters
     *  @return Page<FontFaceRecord>
     */
    public function list(array $filters = []): Page
    {
        $number = self::pageNumber($filters);
        $response = $this->site->read($this->route, self::withIdentity($filters));
        $raw = array_key_exists('offset', $filters)
            ? Page::fromOffsetResponse($response, $filters)
            : Page::fromResponse($response, $number, $filters);
        $items = [];
        foreach ($raw->items as $item) {
            $items[] = $this->recordData($item);
        }
        return new Page(
            $items,
            $raw->number,
            $raw->total,
            $raw->totalPages,
            $raw->nextPage,
            $raw->previousPage,
            $raw->filters,
        );
    }

    /** @param array<string, mixed> $filters
     *  @return Page<FontFaceRecord>
     */
    public function page(array $filters = [], int $number = 1): Page
    {
        return $this->list([...$filters, 'page' => $number]);
    }

    /** @param string|list<string>|null $fields */
    public function get(int $id, string $context = 'view', string | array | null $fields = null): FontFaceRecord
    {
        $query = ['context' => $context];
        if ($fields !== null) {
            $query['_fields'] = $fields;
        }
        return $this->record($this->site->read($this->itemRoute($id), self::withIdentity($query)), $id);
    }

    public function create(FontFaceWrite $write): FontFaceRecord
    {
        return $this->record(ApiResponse::fromHttpResult(
            $this->site->request('POST', $this->route, body: $write->toBody()),
        ));
    }

    public function uploadStream(
        StreamInterface $source,
        string $filename,
        string $mimeType,
        FontFaceWrite $write,
        ?int $maxBytes = null,
    ): FontFaceRecord {
        $expectedMime = self::MIMES[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? null;
        if ($write->settings['src'] !== 'file-0' || $expectedMime !== $mimeType) {
            throw new WordPressSdkException(
                'Invalid font upload source or MIME type.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        [$fileBody] = (new UploadBodyFactory())->build($source, $filename, $mimeType, false, $maxBytes);
        try {
            $body = $write->toBody();
            $multipart = new MultipartStream([
                new MultipartPart('font_face_settings', $body['font_face_settings']),
                new MultipartPart('theme_json_version', (string) $body['theme_json_version']),
                new MultipartPart('file-0', $fileBody, $filename, $mimeType),
            ]);
            return $this->record(ApiResponse::fromHttpResult($this->site->requestStream(
                'POST',
                $this->route,
                $multipart,
                ['Content-Type' => 'multipart/form-data; boundary=' . $multipart->boundary()],
            )));
        } finally {
            $fileBody->close();
        }
    }

    public function uploadBytes(
        string $bytes,
        string $filename,
        string $mimeType,
        FontFaceWrite $write,
        ?int $maxBytes = null,
    ): FontFaceRecord {
        return $this->uploadStream(
            (new Psr17Factory())->createStream($bytes),
            $filename,
            $mimeType,
            $write,
            $maxBytes,
        );
    }

    public function delete(int $id, bool $force = true): FontFaceDeletion
    {
        $response = ApiResponse::fromHttpResult(
            $this->site->request('DELETE', $this->itemRoute($id), ['force' => $force]),
        );
        if (! is_array($response->data)) {
            throw self::invalid();
        }
        $result = FontFaceDeletion::fromWordPress($response->data);
        if ($result->record->id !== $id || $result->record->parent !== $this->familyId) {
            throw self::invalid();
        }
        return $result;
    }

    private function record(ApiResponse $response, ?int $id = null): FontFaceRecord
    {
        if (! is_array($response->data) || array_is_list($response->data)) {
            throw self::invalid();
        }
        $record = $this->recordData($response->data);
        if ($id !== null && $record->id !== $id) {
            throw self::invalid();
        }
        return $record;
    }

    /** @param array<array-key, mixed> $data */
    private function recordData(array $data): FontFaceRecord
    {
        $record = FontFaceRecord::fromWordPress($data);
        if ($record->parent !== $this->familyId) {
            throw self::invalid();
        }
        return $record;
    }

    private function itemRoute(int $id): string
    {
        if ($id < 1) {
            throw new WordPressSdkException('Font-face ID must be positive.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $this->route . '/' . $id;
    }

    /** @param array<string, mixed> $filters */
    private static function pageNumber(array $filters): int
    {
        $number = $filters['page'] ?? 1;
        if (is_string($number) && preg_match('/^[0-9]+$/D', $number) === 1) {
            $number = (int) $number;
        }
        if (! is_int($number) || $number < 1) {
            throw new WordPressSdkException('Invalid font-face page.', sdkCode: 'wordpresssdk.pagination.invalid');
        }
        return $number;
    }

    /** @param array<string, mixed> $query
     *  @return array<string, mixed>
     */
    private static function withIdentity(array $query): array
    {
        $fields = $query['_fields'] ?? null;
        if (is_string($fields) && $fields !== '') {
            $names = array_map('trim', explode(',', $fields));
            foreach (['id', 'parent'] as $name) {
                if (! in_array($name, $names, true)) {
                    $fields .= ',' . $name;
                }
            }
            $query['_fields'] = $fields;
        } elseif (is_array($fields) && $fields !== []) {
            foreach (['id', 'parent'] as $name) {
                if (! in_array($name, $fields, true)) {
                    $fields[] = $name;
                }
            }
            $query['_fields'] = $fields;
        }
        return $query;
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException('Invalid font-face response.', sdkCode: 'wordpresssdk.response.invalid');
    }
}
