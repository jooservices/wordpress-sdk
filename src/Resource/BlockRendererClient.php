<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\BlockRenderInput;
use JOOservices\WordPressSdk\Dto\BlockRenderResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Server-side rendering of an already registered dynamic WordPress block. */
final readonly class BlockRendererClient
{
    public function __construct(private SiteClient $site)
    {
    }

    public function get(BlockRenderInput $input): BlockRenderResult
    {
        return self::record($this->site->read($input->route(), $input->toParams()));
    }

    public function render(BlockRenderInput $input): BlockRenderResult
    {
        return self::record(ApiResponse::fromHttpResult(
            $this->site->request('POST', $input->route(), body: $input->toParams()),
        ));
    }

    private static function record(ApiResponse $response): BlockRenderResult
    {
        $data = $response->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid block renderer response.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        return BlockRenderResult::fromWordPress($data);
    }
}
