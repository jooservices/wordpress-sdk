<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\TemplateDeletion;
use JOOservices\WordPressSdk\Dto\TemplateWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TemplateWritesClientTest extends TestCase
{
    private const ID = 'vendor/child//single';
    private const CONTENT = '<!-- wp:paragraph --><p><strong>Văn bản</strong></p><!-- /wp:paragraph -->';

    public function testFiveWritesPreserveMarkupAndLiteralId(): void
    {
        $record = self::record();
        $body = json_encode($record, JSON_THROW_ON_ERROR);
        $http = new QueueClient([
            new Response(201, [], $body),
            new Response(200, [], $body),
            new Response(200, [], $body),
            new Response(200, [], $body),
            new Response(200, [], json_encode(['deleted' => true, 'previous' => $record], JSON_THROW_ON_ERROR)),
        ]);
        $client = (new SiteClient('https://example.test', $http))->templateWrites();
        $write = new TemplateWrite(
            content: self::CONTENT,
            title: 'Single',
            slug: 'single',
            theme: 'vendor/child',
            status: 'publish',
            description: 'Page',
            author: 1,
            type: 'wp_template',
            additional: ['is_custom' => true],
        );
        self::assertSame($record, $client->create($write)->data);
        self::assertSame($record, $client->update(self::ID, $write)->data);
        self::assertSame($record, $client->replace(self::ID, $write)->data);
        self::assertSame($record, $client->patch(self::ID, $write)->data);
        $deletion = $client->delete(self::ID);
        self::assertInstanceOf(TemplateDeletion::class, $deletion);
        self::assertSame($record, $deletion->record->data);
        self::assertSame(
            ['POST', 'POST', 'PUT', 'PATCH', 'DELETE'],
            array_map(static fn($request): string => $request->getMethod(), $http->requests),
        );
        self::assertSame('/wp-json/wp/v2/templates', $http->requests[0]->getUri()->getPath());
        foreach (array_slice($http->requests, 1) as $request) {
            self::assertSame('/wp-json/wp/v2/templates/' . self::ID, $request->getUri()->getPath());
        }
        foreach (array_slice($http->requests, 0, 4) as $request) {
            self::assertSame(
                $write->toBody(),
                json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR),
            );
        }
        self::assertSame('force=1', $http->requests[4]->getUri()->getQuery());
    }

    public function testFiveTemplatePartWritesPreserveAreaAndMarkup(): void
    {
        $record = self::record('twentytwentyfive//header');
        $record['type'] = 'wp_template_part';
        $record['area'] = 'header';
        $body = json_encode($record, JSON_THROW_ON_ERROR);
        $http = new QueueClient([
            new Response(201, [], $body),
            new Response(200, [], $body),
            new Response(200, [], $body),
            new Response(200, [], $body),
            new Response(200, [], json_encode(['deleted' => true, 'previous' => $record], JSON_THROW_ON_ERROR)),
        ]);
        $client = (new SiteClient('https://example.test', $http))->templatePartWrites();
        $write = new TemplateWrite(
            content: self::CONTENT,
            slug: 'header',
            type: 'wp_template_part',
            area: 'header',
        );
        $id = 'twentytwentyfive//header';
        self::assertSame($record, $client->create($write)->data);
        self::assertSame($record, $client->update($id, $write)->data);
        self::assertSame($record, $client->replace($id, $write)->data);
        self::assertSame($record, $client->patch($id, $write)->data);
        self::assertSame($record, $client->delete($id)->record->data);
        self::assertSame('header', $write->toBody()['area']);
        self::assertSame('/wp-json/wp/v2/template-parts', $http->requests[0]->getUri()->getPath());
        foreach (array_slice($http->requests, 1) as $request) {
            self::assertSame('/wp-json/wp/v2/template-parts/' . $id, $request->getUri()->getPath());
        }
        foreach (array_slice($http->requests, 0, 4) as $request) {
            self::assertSame(
                $write->toBody(),
                json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR),
            );
        }
        self::assertSame('force=1', $http->requests[4]->getUri()->getQuery());
    }

    public function testTemplatePartWritesRejectWrongTypeAndInvalidId(): void
    {
        $template = self::record('twentytwentyfive//header');
        $http = new QueueClient([new Response(200, [], json_encode($template, JSON_THROW_ON_ERROR))]);
        $client = (new SiteClient('https://example.test', $http))->templatePartWrites();
        self::assertError(
            static fn() => $client->create(new TemplateWrite(area: 'header')),
            'wordpresssdk.response.invalid',
        );
        $http = new RecordingClient(new Response(200, [], '{}'));
        $client = (new SiteClient('https://example.test', $http))->templatePartWrites();
        self::assertError(
            static fn() => $client->delete('bad/id'),
            'wordpresssdk.request.invalid',
        );
        self::assertNull($http->request);
        $deletion = ['deleted' => true, 'previous' => $template];
        self::assertError(
            static fn() => TemplateDeletion::fromWordPress($deletion, 'wp_template_part'),
            'wordpresssdk.response.invalid',
        );
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient('https://example.test', $http);
        self::assertError(
            static fn() => $site->templatePartWrites()->create(new TemplateWrite(type: 'wp_template')),
            'wordpresssdk.request.invalid',
        );
        self::assertError(
            static fn() => $site->templateWrites()->create(new TemplateWrite(area: 'header')),
            'wordpresssdk.request.invalid',
        );
        self::assertNull($http->request);
    }

    public function testSparseWriteAndInvalidAdditionalFields(): void
    {
        self::assertSame([], (new TemplateWrite())->toBody());
        self::assertSame(['content' => self::CONTENT], (new TemplateWrite(content: self::CONTENT))->toBody());
        $invalid = [['content' => 'duplicate'], ['area' => 'duplicate'], ['id' => self::ID], [1 => 'bad']];
        foreach ($invalid as $additional) {
            self::assertError(
                static fn() => (new TemplateWrite(additional: $additional))->toBody(),
                'wordpresssdk.request.invalid',
            );
        }
    }

    public function testInvalidIdsFailBeforeHttp(): void
    {
        $invalidIds = [
            '', 'single', 'theme//.', 'theme//..', 'theme///single',
            '../secret//single', 'theme//single?bad',
        ];
        foreach ($invalidIds as $id) {
            $http = new RecordingClient(new Response(200, [], '{}'));
            $client = (new SiteClient('https://example.test', $http))->templateWrites();
            self::assertError(static fn() => $client->update($id, new TemplateWrite()), 'wordpresssdk.request.invalid');
            self::assertError(static fn() => $client->delete($id), 'wordpresssdk.request.invalid');
            self::assertNull($http->request);
        }
    }

    public function testMalformedResponsesAndIdentityMismatch(): void
    {
        foreach (['null', '[]', '{}', '{"id":"wrong//slug","type":"wp_template_part"}'] as $payload) {
            $http = new QueueClient([new Response(200, [], $payload)]);
            $client = (new SiteClient('https://example.test', $http))->templateWrites();
            self::assertError(
                static fn() => $client->create(new TemplateWrite()),
                'wordpresssdk.response.invalid',
            );
        }
        $http = new QueueClient([
            new Response(200, [], json_encode(self::record('other//single'), JSON_THROW_ON_ERROR)),
        ]);
        $client = (new SiteClient('https://example.test', $http))->templateWrites();
        self::assertError(
            static fn() => $client->update(self::ID, new TemplateWrite()),
            'wordpresssdk.response.invalid',
        );
        $invalidDeletions = ['null', '[]', '{}', '{"deleted":false,"previous":{}}', '{"deleted":true,"previous":[]}'];
        foreach ($invalidDeletions as $payload) {
            $http = new QueueClient([new Response(200, [], $payload)]);
            self::assertError(
                static fn() => (new SiteClient('https://example.test', $http))->templateWrites()->delete(self::ID),
                'wordpresssdk.response.invalid',
            );
        }
    }

    public function testPermissionAndMissingErrorsRemainMapped(): void
    {
        $errors = [
            [403, 'rest_cannot_edit', 'wordpresssdk.auth.forbidden'],
            [404, 'rest_template_not_found', 'wordpresssdk.resource.missing'],
        ];
        foreach ($errors as [$status, $code, $expected]) {
            $payload = ['code' => $code, 'message' => 'Denied', 'data' => ['status' => $status]];
            $http = new QueueClient([new Response($status, [], json_encode($payload, JSON_THROW_ON_ERROR))]);
            $client = (new SiteClient('https://example.test', $http))->templateWrites();
            self::assertError(
                static fn() => $client->update(self::ID, new TemplateWrite()),
                $expected,
            );
        }
    }

    /** @return array<string, mixed> */
    private static function record(string $id = self::ID): array
    {
        return [
            'id' => $id,
            'type' => 'wp_template',
            'content' => ['raw' => self::CONTENT, 'rendered' => self::CONTENT],
            'title' => ['raw' => 'Single', 'rendered' => 'Single'],
        ];
    }

    private static function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
