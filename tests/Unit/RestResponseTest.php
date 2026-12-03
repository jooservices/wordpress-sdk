<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\RestResponse;
use PHPUnit\Framework\TestCase;

final class RestResponseTest extends TestCase
{
    public function testPaginationHeadersAreCaseInsensitive(): void
    {
        $response = new RestResponse(200, [], ['x-wp-total' => ['12'], 'X-WP-TotalPages' => ['3']]);
        self::assertSame(12, $response->total());
        self::assertSame(3, $response->totalPages());
    }

    public function testMissingOrInvalidPaginationHeadersAreNull(): void
    {
        $response = new RestResponse(200, [], ['X-WP-Total' => ['invalid']]);
        self::assertNull($response->total());
        self::assertNull($response->totalPages());
    }
}
