<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Pagination\Paginator;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class PaginatorTest extends TestCase
{
    public function testIteratorRetainsFiltersAndStopsAtLastPage(): void
    {
        $http = new class implements ClientInterface {
            /** @var list<string> */
            public array $uris = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->uris[] = (string) $request->getUri();
                $page = count($this->uris);

                return new Response(
                    200,
                    ['X-WP-Total' => '2', 'X-WP-TotalPages' => '2'],
                    '[{"id":' . $page . '}]',
                );
            }
        };
        $paginator = new Paginator(
            new RequestExecutor('https://example.test/?rest_route=/', $http),
            'wp/v2/posts',
            ['search' => 'Xin chào', 'per_page' => 1],
        );
        $pages = iterator_to_array($paginator->pages());

        self::assertCount(2, $pages);
        self::assertSame(1, $pages[0]->items[0]['id']);
        self::assertSame(2, $pages[1]->items[0]['id']);
        self::assertSame(1, $pages[1]->previousPage);
        self::assertNull($pages[1]->nextPage);
        self::assertSame([
            'https://example.test/?rest_route=/wp/v2/posts&search=Xin%20ch%C3%A0o&per_page=1&page=1',
            'https://example.test/?rest_route=/wp/v2/posts&search=Xin%20ch%C3%A0o&per_page=1&page=2',
        ], $http->uris);
    }

    public function testPageValidationIsExplicit(): void
    {
        $http = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return new Response(200, [], '[]');
            }
        };
        $executor = new RequestExecutor('https://example.test/wp-json/', $http);
        foreach ([0, -1] as $number) {
            try {
                (new Paginator($executor, 'wp/v2/posts'))->page($number);
                self::fail('Expected invalid page number.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            }
        }
        foreach ([['page' => 2], ['offset' => 1]] as $filters) {
            try {
                new Paginator($executor, 'wp/v2/posts', $filters);
                self::fail('Expected ambiguous pagination filter.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            }
        }
    }

    public function testIteratorStopsAtConfiguredPageLimit(): void
    {
        $http = new class implements ClientInterface {
            public int $requests = 0;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests++;

                return new Response(200, ['X-WP-TotalPages' => '3'], '[]');
            }
        };
        $pages = new Paginator(new RequestExecutor('https://example.test/wp-json/', $http), 'wp/v2/posts');

        try {
            iterator_to_array($pages->pages(maxPages: 2));
            self::fail('Expected bounded pagination to stop.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.limit', $error->errorCode());
            self::assertSame(2, $http->requests);
        }

        try {
            iterator_to_array($pages->pages(maxPages: 0));
            self::fail('Expected an invalid page limit.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.pagination.invalid', $error->errorCode());
            self::assertSame(2, $http->requests);
        }
    }
}
